<?php

declare(strict_types=1);

namespace App\Resource\Service;

use App\Common\ValueObject\Rounding;
use App\Planet\Model\Planet;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\POI\Model\SalvageableField;
use App\POI\Model\SpaceStation;
use App\Resource\Exception\InsufficientStockException;
use App\Resource\Model\ResourceDeposit;
use App\Resource\ValueObject\ProductionPause;
use App\Resource\ValueObject\RefinementRecipe;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StockOverflow;
use App\Resource\ValueObject\StorageKind;
use App\Resource\Model\Resource;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\FleetSupplies;
use DateTimeImmutable;
use InvalidArgumentException;
use LogicException;
use Symfony\Contracts\Service\ResetInterface;

/**
 * T-213: Die einzige Stelle, die Bestände ändert (Rohstoffe und Bevölkerung auf
 * Planeten, Schiffen, Stationen und in Vorkommen).
 *
 * - Kein Bestand wird negativ.
 * - Gutschriften enden am Volumen der Lagerart (T-257), bei Schüttgut schon am Anteil des Rohstoffs (T-357). Der Überschuss
 *   verfällt und steht in `pullOverflow()` für den Hinweis bereit. Ausnahmen: der Vorrat einer Gründung kommt ganz an (T-320),
 *   ihre Fracht bis zum vollen Lager, und Schüttgut, das beim Entladen nicht passt, bleibt im Schiff.
 * - Produktion verliert nichts: Minen, Hütten und Versorger pausieren bei vollem Lager
 *   und an der Grenze, die der Spieler für den Rohstoff setzt (T-257).
 * - Gebundene Bevölkerung (Besatzung, Passagiere) wird an ihrem Heimatplaneten
 *   freigegeben oder abgezogen, nie am Liegeplatz.
 *
 * Andere Klassen dürfen die Setter der Models nicht aufrufen, das prüft
 * `StockChangesOnlyInLedgerTest`. $now ist immer die Spielzeit: ohne sie zählen
 * gerade fertige Depots nicht mit.
 */
class StockLedger implements ResetInterface
{
    /** @var array<string, StockOverflow> */
    private array $overflow = [];

    /** @var array<string, StockOverflow> T-313: schon gespeichert, `discardOverflow()` lässt es stehen */
    private array $bookedOverflow = [];

    /** @var array<string, array<string, ProductionPause>>|null nur während `trial()` */
    private ?array $pauses = null;

    public function __construct(private readonly ?PlanetRepository $planets = null)
    {
    }

    // --- Rohstoffe auf dem Planeten ---

    /**
     * Schreibt gut, was ins Lager passt. Der Rest verfällt.
     *
     * @return int die tatsächlich gutgeschriebene Menge
     */
    public function credit(Planet $planet, ResourceType $type, int $amount, ?DateTimeImmutable $now): int
    {
        $this->requireNonNegative($amount);

        return $this->creditUpTo($planet, $type, $amount, $planet->maxAddableQuantity($type, $amount, $now));
    }

    private function creditUpTo(Planet $planet, ResourceType $type, int $amount, int $room): int
    {
        $resource = $planet->ensureResource($type);
        $credited = min($amount, $room);
        $resource->setAmount($resource->getAmount() + $credited);
        $this->recordOverflow($planet, $type, $amount - $credited);

        return $credited;
    }

    /**
     * T-261: Lässt nach einem Abriss verfallen, was nicht mehr ins Lager passt, höchstens
     * `$lostVolume` m³ (das Volumen des abgerissenen Gebäudes). Die größten Bestände zuerst;
     * der Verlust steht in `pullOverflow()`.
     */
    public function expireOverCapacity(Planet $planet, StorageKind $kind, int $lostVolume, ?DateTimeImmutable $now): void
    {
        $used = $planet->getStorageVolumeUsed($kind);
        $target = $used - min($lostVolume, $used - $planet->getStorageVolumeCapacity($kind, $now));
        if ($target >= $used) {
            return;
        }

        $volumeOf = static fn (Resource $r): float => $r->getAmount() * ResourceVolumeConfig::getMultiForResource($r->getType());
        $stocks = array_filter(
            $planet->getResources()->toArray(),
            static fn (Resource $r): bool => $r->getType()->getStorageKind() === $kind && $volumeOf($r) > 0,
        );
        usort($stocks, static fn (Resource $a, Resource $b): int => $volumeOf($b) <=> $volumeOf($a));

        foreach ($stocks as $stock) {
            $excess = $planet->getStorageVolumeUsed($kind) - $target;
            if ($excess <= 0) {
                return;
            }
            $multi = ResourceVolumeConfig::getMultiForResource($stock->getType());
            $lost = min($stock->getAmount(), (int) Rounding::ceil($excess / $multi));
            $stock->setAmount($stock->getAmount() - $lost);
            $this->recordOverflow($planet, $stock->getType(), $lost);
        }
    }

    /**
     * Bucht genau diese Menge ab oder wirft, ohne etwas zu ändern.
     */
    public function debit(Planet $planet, ResourceType $type, int $amount): void
    {
        $this->requireNonNegative($amount);
        $available = $planet->getResourceAmount($type);
        $this->requireAvailable($type->value, $amount, $available);
        if ($amount > 0) {
            $planet->getResource($type)->setAmount($available - $amount);
        }
    }

    /**
     * Bucht höchstens diese Menge ab (Verbrauch, der auch teilweise gedeckt sein darf).
     *
     * @return int die tatsächlich verbrauchte Menge
     */
    public function consume(Planet $planet, ResourceType $type, int $amount): int
    {
        $this->requireNonNegative($amount);
        $taken = min($amount, $planet->getResourceAmount($type));
        $this->debit($planet, $type, $taken);

        return $taken;
    }

    /**
     * Bucht über alle Planeten des Spielers ab, in deren Reihenfolge.
     */
    public function debitPlayer(Player $player, ResourceType $type, int $amount): void
    {
        $this->requireNonNegative($amount);
        $available = 0;
        foreach ($player->getPlanets() as $planet) {
            $available += $planet->getResourceAmount($type);
        }
        $this->requireAvailable($type->value, $amount, $available);

        foreach ($player->getPlanets() as $planet) {
            $amount -= $this->consume($planet, $type, $amount);
        }
    }

    /**
     * Ertrag ohne Einsatz (Wasser, Nahrung, Sauerstoff): was nicht ins Lager passt oder über
     * der Grenze des Rohstoffs liegt (T-257), wird nicht erzeugt. Anders als bei credit() verfällt nichts, also gibt es keinen Hinweis.
     *
     * @return int die tatsächlich erzeugte Menge
     */
    public function produce(Planet $planet, ResourceType $type, int $amount, ?DateTimeImmutable $now): int
    {
        $this->requireNonNegative($amount);

        $producible = $planet->maxProducibleQuantity($type, $amount, $now);
        if ($producible < $amount) {
            $this->recordPause($planet, $type, $now);
        }

        return $this->credit($planet, $type, $producible, $now);
    }

    /**
     * Fördert aus dem Vorkommen, höchstens so viel, wie ins Lager passt. Das Vorkommen
     * sinkt nur um diese Menge: bei vollem Lager pausiert die Mine.
     *
     * @return int die tatsächlich geförderte Menge
     */
    public function mine(Planet $planet, ResourceDeposit $deposit, int $amount, ?DateTimeImmutable $now): int
    {
        $this->requireNonNegative($amount);
        $this->requireAvailable($deposit->getResourceType()->value, $amount, $deposit->getAmount());
        $mined = $this->produce($planet, $deposit->getResourceType(), $amount, $now);
        $deposit->setAmount($deposit->getAmount() - $mined);

        return $mined;
    }

    /**
     * Verhüttet höchstens $units Einheiten und nur so viele, wie danach ins Lager passen.
     * Der Platz, den der Einsatz freigibt, zählt mit. Ohne Platz wird nichts verbraucht.
     *
     * @param (callable(int): int)|null $yieldOf T-241: Ertrag aus so vielen bezahlten Einheiten, ohne Angabe 1:1
     *
     * @return int die tatsächlich bezahlten Einheiten
     */
    public function refine(
        Planet $planet,
        RefinementRecipe $recipe,
        int $units,
        ?DateTimeImmutable $now,
        ?callable $yieldOf = null,
    ): int {
        $this->requireNonNegative($units);
        foreach ($recipe->iterateInputs() as [$input, $perUnit]) {
            $this->requireAvailable($input->value, $perUnit * $units, $planet->getResourceAmount($input));
        }

        for ($wanted = $units; $units > 0; --$units) {
            foreach ($recipe->iterateInputs() as [$input, $perUnit]) {
                $this->debit($planet, $input, $perUnit * $units);
            }
            $yield = $yieldOf === null ? $units : $yieldOf($units);
            if ($planet->maxProducibleQuantity($recipe->output, $yield, $now) === $yield) {
                if ($units < $wanted) {
                    $this->recordPause($planet, $recipe->output, $now);
                }

                $this->produce($planet, $recipe->output, $yield, $now);

                return $units;
            }
            foreach ($recipe->iterateInputs() as [$input, $perUnit]) {
                $resource = $planet->getResource($input);
                $resource->setAmount($resource->getAmount() + $perUnit * $units);
            }
        }
        if ($wanted > 0) {
            $this->recordPause($planet, $recipe->output, $now);
        }

        return 0;
    }

    /** Legt ein neues Vorkommen an (Startausstattung, Galaxie). */
    public function createDeposit(Planet $planet, ResourceType $type, int $amount): void
    {
        $this->requireNonNegative($amount);
        $planet->addDeposit(ResourceDeposit::generateDepositWithAmount($type, $amount));
        // T-262: ohne Bestandszeile bricht der Tick ab, sobald eine Mine fördert
        $planet->ensureResource($type);
    }

    // --- Rohstoffe umladen ---

    public function loadFromPlanet(Planet $planet, Ship $ship, ResourceType $type, int $amount): void
    {
        $this->requireAvailable($type->value, $amount, $planet->getResourceAmount($type));
        $ship->loadResourceCargo($type, $amount);
        $this->debit($planet, $type, $amount);
    }

    /**
     * Entlädt diese Menge. Ohne Raumhafen geht ein Teil beim Eintritt verloren (T-331). Was nicht ins Lager passt, verfällt
     * und steht in `pullOverflow()`. T-357: Schüttgut verfällt nicht, was über Anteil oder Platz liegt, bleibt im Schiff.
     *
     * @return int die tatsächlich gutgeschriebene Menge
     */
    public function unloadToPlanet(
        Ship $ship,
        Planet $planet,
        ResourceType $type,
        int $amount,
        ?DateTimeImmutable $now,
    ): int {
        $landing = $planet->getCargoLanding($now);
        if (!$landing->accepts($type)) {
            throw new LogicException(sprintf('Planet has no spaceport for %s', $type->value));
        }
        if ($type->getStorageKind() === StorageKind::BULK) {
            $this->requireAvailable($type->value, $amount, $ship->getCargo()->getResource($type));
            $amount = $planet->getUnloadableQuantity($type, $amount, $now);
            if ($amount === 0) {
                return 0;
            }
        }
        $ship->unloadResourceCargo($type, $amount);

        return $this->credit($planet, $type, $landing->landed($type, $amount), $now);
    }

    /**
     * T-296: Gründung, entlädt die ganze Rohstoff-Fracht. Das Kolonieschiff landet selbst, darum gilt die Regel für
     * Raumhäfen (T-331) hier nicht. Was nicht ins Lager passt, verfällt. T-357: Die Anteile gelten hier nicht: das Schiff
     * verschwindet danach, und vor der Gründung konnte der Spieler sie nicht verteilen.
     */
    public function unloadAllToPlanet(Ship $ship, Planet $planet, ?DateTimeImmutable $now): void
    {
        foreach ($ship->getCargo()->getResources() as $value => $amount) {
            $type = ResourceType::from($value);
            $ship->unloadResourceCargo($type, $amount);
            $this->creditUpTo($planet, $type, $amount, $planet->physicalRoom($type, $now));
        }
    }

    /**
     * T-287: Füllt den Tank bis zu dieser Menge je Wasser, Nahrung und Sauerstoff, soweit der
     * Bestand des Planeten reicht. Der Aufrufer hält die Tankgröße ein (`ShipTankService`).
     */
    public function fillTank(Planet $planet, Ship $ship, int $level): void
    {
        $supplies = [];
        foreach (Ship::TANK_RESOURCES as $type) {
            $current = $ship->getSupply($type);
            $room = max(0, $level - $current);
            $supplies[] = $current + $this->consume($planet, $type, $room);
        }
        $ship->setSupplies(...$supplies);
    }

    /**
     * T-295: Einmalig für alte Spielstände: füllt den Tank ohne Bestand auf, auch über seine Größe hinaus.
     */
    public function grantTank(Ship $ship, int $level): void
    {
        $this->requireNonNegative($level);
        $ship->overfillSupplies($level);
    }

    /** T-287: Verbrauch aus dem Tank. Reicht er nicht, ist er danach leer. */
    public function drainTank(Ship $ship, int $supplies): void
    {
        $this->requireNonNegative($supplies);
        $ship->setSupplies(...array_map(
            static fn (ResourceType $type): int => max(0, $ship->getSupply($type) - $supplies),
            Ship::TANK_RESOURCES,
        ));
    }

    /**
     * T-328: Verbrauch eines Flugs, je Schiff gleich viel: erst aus dem eigenen Tank, was fehlt aus der Fracht der Transporter
     * der Flotte. Reicht beides nicht (Rückweg nach einem Abbruch), ist danach alles leer.
     *
     * @param iterable<Ship> $ships alle Schiffe der Flotte
     */
    public function burnSupplies(iterable $ships, int $supplies): void
    {
        $this->requireNonNegative($supplies);
        $fromCargo = FleetSupplies::cargoUse($ships, $supplies);
        foreach ($ships as $ship) {
            $this->drainTank($ship, $supplies);
            foreach ($fromCargo[(string) $ship->getId()] ?? [] as $resource => $amount) {
                $ship->unloadResourceCargo(ResourceType::from($resource), $amount);
            }
        }
    }

    /**
     * T-227, T-294: Vorräte und Baumaterial der Siedler, vom Abflugplaneten bis zu diesen Mengen
     * aufgefüllt. Bucht alles oder wirft, ohne etwas zu ändern.
     *
     * @param array<string, int> $amounts ResourceType-Wert => Menge an Bord danach
     */
    public function loadColonySupplies(Planet $from, Ship $ship, array $amounts): void
    {
        $missing = [];
        foreach ($amounts as $value => $amount) {
            $type = ResourceType::from($value);
            $this->requireNonNegative($amount);
            $missing[$value] = max(0, $amount - $ship->getColonySupply($type));
            $this->requireAvailable($value, $missing[$value], $from->getResourceAmount($type));
        }
        foreach ($missing as $value => $amount) {
            $type = ResourceType::from($value);
            $this->debit($from, $type, $amount);
            $ship->setColonySupply($type, $ship->getColonySupply($type) + $amount);
        }
    }

    /**
     * T-294: Gründung. T-320: Die Vorräte kommen ganz an, auch über die Lagergrenze hinaus: das Grundlager fasst den
     * 2-Tage-Vorrat vieler Planetentypen nicht. Solange es überfüllt ist, pausiert dort die Produktion.
     */
    public function unloadColonySupplies(Ship $ship, Planet $colony): void
    {
        foreach ($ship->getColonySupplies() as $value => $amount) {
            $type = ResourceType::from($value);
            $ship->setColonySupply($type, 0);
            $stock = $colony->ensureResource($type);
            $stock->setAmount($stock->getAmount() + $amount);
        }
    }

    /** T-294: Zurück vom abgebrochenen Flug. Was nicht ins Lager passt, bleibt an Bord. */
    public function returnColonySupplies(Ship $ship, Planet $port, ?DateTimeImmutable $now): void
    {
        foreach ($ship->getColonySupplies() as $value => $amount) {
            $type = ResourceType::from($value);
            $returned = $this->credit($port, $type, $port->maxAddableQuantity($type, $amount, $now), $now);
            $ship->setColonySupply($type, $amount - $returned);
        }
    }

    /** T-338: Geschenkter Vorrat (alte Spielstände, Demo-Guthaben), auch über die Lagergrenze hinaus. */
    public function grantStock(Planet $planet, ResourceType $type, int $amount): void
    {
        $this->requireNonNegative($amount);
        $stock = $planet->ensureResource($type);
        $stock->setAmount($stock->getAmount() + $amount);
    }

    /** T-338: Einmalig für alte Spielstände: ein Vorrat der Siedler, der beim Abflug noch nicht nötig war. */
    public function grantColonySupplies(Ship $ship, ResourceType $type, int $amount): void
    {
        $this->requireNonNegative($amount);
        $ship->setColonySupply($type, $ship->getColonySupply($type) + $amount);
    }

    /** T-358: Fracht für die Kopie eines Schiffs, mit der ein Flug nur durchgerechnet wird (`Ship::detachedCopy()`). */
    public function grantCargo(Ship $copy, ResourceType $type, int $amount): void
    {
        $this->requireNonNegative($amount);
        $copy->loadResourceCargo($type, $amount);
    }

    public function loadFromStation(SpaceStation $station, Ship $ship, ResourceType $type, int $amount): void
    {
        $this->requireAvailable($type->value, $amount, $station->getStorage()->getResource($type));
        $ship->loadResourceCargo($type, $amount);
        $station->getStorage()->unloadResource($type, $amount);
    }

    public function unloadToStation(Ship $ship, SpaceStation $station, ResourceType $type, int $amount): void
    {
        if ($amount > $station->getStorageFreeUnits()) {
            throw new LogicException(sprintf('Station has no room for %d %s', $amount, $type->value));
        }
        $ship->unloadResourceCargo($type, $amount);
        $station->getStorage()->loadResource($type, $amount);
    }

    /** T-357: Abgeworfen ist verloren, der Platz im Lager ist frei. */
    public function discard(Planet $planet, ResourceType $type, int $amount): void
    {
        $this->debit($planet, $type, $amount);
    }

    /** T-361: Verfall einer Ruine: jeder Bestand verliert diesen Anteil, abgerundet auf ganze Einheiten. Kein Hinweis, der Planet ist frei. */
    public function decayStocks(Planet $planet, int $percent): void
    {
        foreach ($planet->getResources() as $resource) {
            $resource->setAmount(intdiv($resource->getAmount() * (100 - $percent), 100));
        }
    }

    /** T-350: Abgeworfen ist verloren, nichts landet auf einem Planeten oder im All. */
    public function jettison(Ship $ship, ResourceType $type, int $amount): void
    {
        $ship->unloadResourceCargo($type, $amount);
    }

    public function salvage(SalvageableField $field, Ship $ship, ResourceType $type, int $amount): void
    {
        $this->requireAvailable($type->value, $amount, $field->getAmount($type));
        $ship->loadResourceCargo($type, $amount);
        $field->extract($type, $amount);
    }

    // --- Bevölkerung auf dem Planeten ---

    /**
     * Natürliches Wachstum, begrenzt durch das Bevölkerungslimit.
     *
     * @return int die tatsächliche Zunahme
     */
    public function growPopulation(Planet $planet, int $amount): int
    {
        $before = $planet->getPopulation()->getTotal();
        $planet->getPopulation()->grow($amount);

        return $planet->getPopulation()->getTotal() - $before;
    }

    public function killPopulation(Planet $planet, int $amount): void
    {
        $planet->getPopulation()->kill($amount);
    }

    public function bindPopulation(Planet $planet, int $amount, bool $keepsAlive = false): void
    {
        $planet->getPopulation()->assign($amount, $keepsAlive);
    }

    /**
     * Gibt gebundene Stellen frei, höchstens so viele wie es gibt. Frei wird erst jemand, wenn die Einwohner
     * die übrigen Stellen decken (T-345).
     *
     * @return int die tatsächlich freigegebene Zahl
     */
    public function releasePopulation(Planet $planet, int $amount): int
    {
        $released = min($amount, $planet->getPopulation()->getPositions());
        $planet->getPopulation()->release($released);

        return $released;
    }

    /** T-361: Stellen der Gebäude einer Ruine, die gerade neu besiedelt wird. Vor den ersten Siedlern aufrufen. */
    public function restorePositions(Planet $planet, int $positions): void
    {
        $planet->getPopulation()->restorePositions($positions);
    }

    /**
     * T-361: Der Heimatplanet des Schiffs ist ausgestorben, die Besatzung lebt noch. Sie gehört jetzt zu `$home` und belegt dort Stellen,
     * höchstens so viele, wie frei sind. Das Schiff merkt sich die Zahl: mehr darf es dort später nicht freigeben, sonst verlören die
     * Gebäude der Heimat ihre Stellen.
     */
    public function rehomeCrew(Ship $ship, ?Planet $home): void
    {
        $bound = $home === null ? 0 : min($ship->getPopulationAssigned(), $home->getPopulation()->getFree());
        $ship->moveHome($home, $bound);
        if ($home !== null) {
            $this->bindPopulation($home, $bound);
        }
    }

    // --- Bevölkerung umladen ---

    /**
     * Passagiere bleiben an ihrem Heimatplaneten gebunden, bis sie anderswo aussteigen.
     */
    public function loadPopulationFromPlanet(Planet $planet, Ship $ship, int $amount): void
    {
        $this->requireAvailable('population', $amount, $planet->getPopulation()->getFree());
        $ship->loadPopCargo($amount, $planet->getId());
        $this->bindPopulation($planet, $amount);
    }

    /**
     * Lässt höchstens so viele Passagiere aussteigen, wie der Planet aufnimmt
     * (Bevölkerungslimit, T-257: kein Lagerplatz). Die übrigen bleiben an Bord. Wer hier zu
     * Hause ist, braucht keinen Platz und steigt zuerst aus.
     *
     * @return int die Zahl der ausgestiegenen Passagiere
     */
    public function unloadPopulationToPlanet(Ship $ship, Planet $planet, int $amount): int
    {
        $this->requireNonNegative($amount);
        $this->requireAvailable('population', $amount, $ship->getCargo()->getPopCount());
        $homeId = $planet->getId();
        $origins = $this->originPlanets($ship, $planet);

        $returning = min(
            $amount,
            $ship->getCargo()->getPopOrigins()[(string) $homeId] ?? 0,
            $planet->getPopulation()->getPositions(),
        );
        $arriving = min($amount - $returning, $this->populationRoom($planet));
        if ($returning + $arriving === 0) {
            return 0;
        }

        $leaving = $ship->unloadPopCargo($returning + $arriving, $homeId);
        $this->releasePopulation($planet, $returning);
        // Erst ankommen, dann am alten Heimatplaneten abziehen: beides sind verschiedene Planeten.
        $this->growPopulation($planet, $arriving);
        unset($leaving[(string) $homeId]);
        $this->removeBoundAtHome($leaving, $origins);

        return $returning + $arriving;
    }

    public function loadPopulationFromStation(SpaceStation $station, Ship $ship, int $amount): void
    {
        $this->requireAvailable('population', $amount, $station->getPopulationOnStation());
        $ship->loadPopCargo($amount);
        $station->setPopulationOnStation($station->getPopulationOnStation() - $amount);
    }

    public function unloadPopulationToStation(Ship $ship, SpaceStation $station, int $amount): void
    {
        $this->requireAvailable('population', $amount, $ship->getCargo()->getPopCount());
        $origins = $this->originPlanets($ship);
        $leaving = $ship->unloadPopCargo($amount);
        $station->setPopulationOnStation($station->getPopulationOnStation() + $amount);
        $this->removeBoundAtHome($leaving, $origins);
    }

    /**
     * Schiff verloren: Besatzung und Passagiere sterben. Abgezogen wird an ihren
     * Heimatplaneten, egal wo das Schiff lag.
     */
    public function loseShipPopulation(Ship $ship): void
    {
        $origins = $this->originPlanets($ship);
        $passengers = $ship->getCargo()->getPopCount();
        if ($passengers > 0) {
            $this->removeBoundAtHome($ship->unloadPopCargo($passengers), $origins);
        }

        $home = $ship->getHomePlanet();
        if ($home !== null) {
            $this->removeBound($home, $ship->getPopulationBound());
        }
    }

    /**
     * Kolonisation: Besatzung und Passagiere verlassen ihre Heimatplaneten und
     * besiedeln das Ziel, soweit dort Platz ist.
     */
    public function settleShipPopulation(Ship $ship, Planet $target): void
    {
        $settlers = $ship->getPopulationAssigned() + $ship->getCargo()->getPopCount();
        $this->loseShipPopulation($ship);
        $this->growPopulation($target, min($settlers, $this->populationRoom($target)));
    }

    // --- Hinweis auf verfallenen Überschuss ---

    /**
     * Liefert den seit dem letzten Aufruf verfallenen Überschuss, je Planet und
     * Rohstoff summiert, und leert die Liste.
     *
     * @return list<StockOverflow>
     */
    public function pullOverflow(): array
    {
        $this->keepOverflow();
        $overflow = array_values($this->bookedOverflow);
        $this->bookedOverflow = [];

        return $overflow;
    }

    /**
     * T-313: Das bisher Verfallene ist gespeichert. Der Hinweis bleibt, auch wenn die folgende Aktion
     * abgelehnt wird.
     */
    public function keepOverflow(): void
    {
        foreach ($this->overflow as $key => $lost) {
            $before = isset($this->bookedOverflow[$key]) ? $this->bookedOverflow[$key]->amount : 0;
            $this->bookedOverflow[$key] = new StockOverflow($lost->planetId, $lost->resource, $before + $lost->amount);
        }
        $this->overflow = [];
    }

    /** Nach einem Fehler: was die abgebrochene Aktion verfallen ließ, ist nicht gebucht. */
    public function discardOverflow(): void
    {
        $this->overflow = [];
    }

    /**
     * T-310: Bucht zur Probe auf Kopien (`Planet::detachedCopy()`). Verfallenes erscheint danach nicht
     * in `pullOverflow()`.
     *
     * @return array<string, array<string, ProductionPause>> Planet-ID => ResourceType-Wert => Grund, warum
     *                                                       weniger erzeugt wurde als möglich
     */
    public function trial(callable $bookings): array
    {
        $overflow = $this->overflow;
        $this->pauses = [];
        try {
            $bookings();

            return $this->pauses;
        } finally {
            $this->overflow = $overflow;
            $this->pauses = null;
        }
    }

    /** T-279: Läuft gerade ein Probelauf? Dann darf ein Processor außer den Kopien nichts ändern. */
    public function isTrial(): bool
    {
        return $this->pauses !== null;
    }

    public function reset(): void
    {
        $this->overflow = [];
        $this->bookedOverflow = [];
    }

    private function recordPause(Planet $planet, ResourceType $type, ?DateTimeImmutable $now): void
    {
        if ($this->pauses !== null) {
            $this->pauses[(string) $planet->getId()][$type->value] = $planet->getProductionPause($type, $now);
        }
    }

    private function recordOverflow(Planet $planet, ResourceType $type, int $amount): void
    {
        if ($amount <= 0) {
            return;
        }
        $key = $planet->getId() . ':' . $type->value;
        $before = isset($this->overflow[$key]) ? $this->overflow[$key]->amount : 0;
        $this->overflow[$key] = new StockOverflow($planet->getId(), $type, $before + $amount);
    }

    private function populationRoom(Planet $planet): int
    {
        $population = $planet->getPopulation();

        return max(0, $population->getCap() - $population->getTotal());
    }

    /**
     * Löst die Heimatplaneten der Passagiere auf, bevor etwas gebucht wird.
     *
     * @return array<string, Planet>
     */
    private function originPlanets(Ship $ship, ?Planet $destination = null): array
    {
        $known = [];
        foreach ([$destination, $ship->getHomePlanet()] as $planet) {
            if ($planet !== null) {
                $known[(string) $planet->getId()] = $planet;
            }
        }

        $origins = [];
        foreach (array_keys($ship->getCargo()->getPopOrigins()) as $id) {
            $origins[$id] = $known[$id]
                ?? $this->planets?->find(new PlanetId($id))
                ?? throw new LogicException(sprintf('Home planet %s of passengers not found', $id));
        }

        return $origins;
    }

    /**
     * @param array<string, int> $leaving Personen je Heimatplanet
     * @param array<string, Planet> $origins
     */
    private function removeBoundAtHome(array $leaving, array $origins): void
    {
        foreach ($leaving as $id => $amount) {
            $this->removeBound($origins[$id], $amount);
        }
    }

    private function removeBound(Planet $home, int $amount): void
    {
        $this->killPopulation($home, $this->releasePopulation($home, $amount));
    }

    private function requireNonNegative(int $amount): void
    {
        if ($amount < 0) {
            throw new InvalidArgumentException(sprintf('Booking amount must be >= 0, got %d', $amount));
        }
    }

    private function requireAvailable(string $stock, int $amount, int $available): void
    {
        if ($amount > $available) {
            throw new InsufficientStockException($stock, $amount, $available);
        }
    }
}
