<?php

declare(strict_types=1);

namespace App\Ship\Service;

use App\Fleet\Service\DriveService;
use App\Fleet\ValueObject\Drives;
use App\Fleet\ValueObject\FlightLeg;
use App\Fleet\ValueObject\FlightRoute;
use App\Fleet\ValueObject\StopRefuel;
use App\Planet\Model\Planet;
use App\Planet\Service\StorageRoomService;
use App\Player\Model\Player;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Exception\FlightOutOfRangeException;
use App\Ship\Exception\InsufficientShipSuppliesException;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\FleetSupplies;
use App\SolarSystem\Model\SolarSystem;

/**
 * T-287: Jedes Schiff verbraucht gleich viel Wasser, Nahrung und Sauerstoff aus dem eigenen Tank: beim Bergen je 1 je Tick, im Flug
 * nach der Strecke (`FlightPlan::supplies()`), mit Effizienzforschung etwas weniger (T-295). Gefüllt wird er nur beim Aufbruch, nur am eigenen Planeten.
 * T-306: Getankt wird nur, was Flug, Rückweg und Bergung brauchen, was schon im Tank ist, zählt.
 * T-328: Was die Tanks nicht fassen oder der Bestand nicht hergibt, decken Transporter der Flotte aus ihrer Fracht (`FleetSupplies`).
 * Damit kein Schiff strandet, bleibt an anderen Planeten immer der Heimweg im Tank ($reserve).
 */
readonly class ShipTankService
{
    /** T-306: So lange kann ein Bergungsschiff nach dem Tanken arbeiten, den Rückweg nicht mitgezählt. */
    public const SALVAGE_TICKS = 48;

    public function __construct(private StockLedger $stock, private DriveService $drives, private StorageRoomService $storageRoom)
    {
    }

    /**
     * Prüft, ohne etwas zu ändern, ob die Flotte diesen Verbrauch je Schiff schafft und danach noch die Reserve hat. T-328: Was die
     * Tanks nicht decken, darf aus der Fracht der Transporter kommen.
     *
     * @param iterable<Ship> $ships
     * @param int            $laterCargo Fracht je Rohstoff, die spätere Etappen brauchen (`FlightRoute::$laterCargo`)
     *
     * @throws FlightOutOfRangeException
     * @throws InsufficientShipSuppliesException
     */
    public function assertCovered(iterable $ships, Planet|SolarSystem|null $port, Player $owner, int $supplies, int $reserve = 0, int $laterCargo = 0): void
    {
        $this->assertInRange($ships, $this->drives->drivesOf($owner), $supplies, $reserve);

        $stock = $this->stockOf($port, $owner);
        $missing = [];
        $needed = $this->stockNeed($ships, $owner, $supplies, $reserve, $laterCargo);
        foreach ($needed as $resource => $amount) {
            if ($amount > ($stock[$resource] ?? 0)) {
                $missing[$resource] = $amount - ($stock[$resource] ?? 0);
            }
        }
        if ($missing !== []) {
            $source = $this->ownPort($port, $owner);
            $tooSmall = $source === null ? [] : $this->storageRoom->tooSmall($source, array_intersect_key($needed, $missing));

            throw new InsufficientShipSuppliesException($missing, $supplies + $reserve, $source !== null, $reserve, $tooSmall);
        }
    }

    /**
     * T-358: Prüft, ohne etwas zu ändern, ob der Abflugplanet einer Handelsroute hergibt, was für Hin- und Rückflug in Tank und Fracht
     * noch fehlt. Bei Zwischenstopps deckt der Tank nur die erste Etappe, an den Stopps wird getankt.
     *
     * @param iterable<Ship> $ships
     * @param int            $supplyCargo Vorrat je Rohstoff, der als Fracht mitfliegt
     *
     * @throws InsufficientShipSuppliesException
     */
    public function assertRoundTripStocked(Planet|SolarSystem|null $port, Player $owner, iterable $ships, FlightRoute $route, int $supplyCargo): void
    {
        $supplies = $route->first()->flight->supplies() + $route->firstReserve();
        $stock = $this->stockOf($port, $owner);
        $needed = $this->roundTripNeed($ships, $owner, $supplies, $supplyCargo);
        $missing = array_filter(array_map(
            static fn (string $type): int => max(0, $needed[$type] - ($stock[$type] ?? 0)),
            array_combine(array_keys($needed), array_keys($needed)),
        ));
        if ($missing !== []) {
            $source = $this->ownPort($port, $owner);
            throw new InsufficientShipSuppliesException(
                $missing,
                // Auf der letzten Etappe steckt die Fracht schon in der Reserve.
                $supplies + ($route->firstReserve() > 0 ? 0 : $supplyCargo),
                $source !== null,
                $route->firstReserve(),
                $source === null ? [] : $this->storageRoom->tooSmall($source, array_intersect_key($needed, $missing)),
            );
        }
    }

    /**
     * @param iterable<Ship> $ships
     *
     * @return array<string, int> ResourceType-Wert => Menge
     */
    private function roundTripNeed(iterable $ships, Player $owner, int $supplies, int $supplyCargo): array
    {
        $drives = $this->drives->drivesOf($owner);
        $needed = [];
        foreach (Ship::TANK_RESOURCES as $type) {
            $inTanks = $aboard = 0;
            foreach ($ships as $ship) {
                $inTanks += max(0, min($drives->tankTicks($ship->getType()), $supplies) - $ship->getSupply($type));
                $aboard += $ship->isTransport() ? $ship->getCargo()->getResource($type) : 0;
            }
            $needed[$type->value] = $inTanks + max(0, $supplyCargo - $aboard);
        }

        return $needed;
    }

    /**
     * T-328: Was mindestens aus dem Bestand des Planeten kommen muss, weil Tanks und Fracht es nicht decken.
     *
     * @param iterable<Ship> $ships
     *
     * @return array<string, int> ResourceType-Wert => Menge, nur was größer als 0 ist
     */
    public function stockNeed(iterable $ships, Player $owner, int $supplies, int $reserve = 0, int $laterCargo = 0): array
    {
        return FleetSupplies::of($ships, $this->drives->drivesOf($owner))->withoutCargo($laterCargo)->fly($supplies + $reserve)->missing();
    }

    /**
     * T-328: Fracht je Rohstoff, die ein Flug mit vollen Tanks noch braucht.
     *
     * @param iterable<Ship> $ships
     */
    public function cargoNeed(iterable $ships, Drives $drives, int $supplies): int
    {
        $need = 0;
        foreach ($ships as $ship) {
            $need += max(0, $supplies - $drives->tankTicks($ship->getType()));
        }

        return $need;
    }

    /**
     * T-328: Fracht, die nach der ersten Etappe auch mit vollen Tanks nötig ist. Sonst nähme ein leerer Stopp sie vorher weg und die
     * Flotte käme später nicht weiter.
     *
     * @param non-empty-list<FlightLeg> $legs
     * @param iterable<Ship>            $ships
     */
    public function laterCargo(array $legs, iterable $ships, Drives $drives, int $reserve): int
    {
        $need = 0;
        foreach (array_slice($legs, 1) as $leg) {
            $need += $this->cargoNeed($ships, $drives, $leg->flight->supplies() + ($leg === $legs[count($legs) - 1] ? $reserve : 0));
        }

        return $need;
    }

    /**
     * T-328: Die Route für eine Vorschau: was bis zum Ziel voraussichtlich aus der Fracht kommt und was für den Heimweg bleiben muss,
     * T-332: und was sie an jedem Stopp tankt, mit den heutigen Beständen am Start und an den Stopps und ohne "Tanks ganz füllen".
     *
     * @param iterable<Ship>     $ships
     * @param array<string, int> $reserved ResourceType-Wert => Menge, die der Start nicht in den Tank füllen darf
     */
    public function withSupplyUse(iterable $ships, Planet|SolarSystem|null $port, Player $owner, FlightRoute $route, array $reserved = []): FlightRoute
    {
        $drives = $this->drives->drivesOf($owner);
        $before = $supplies = FleetSupplies::of($ships, $drives);
        $refuels = [];
        $reserve = 0;
        for ($rest = $route; $rest !== null; $rest = $rest->afterFirst()) {
            $used = $rest->first()->flight->supplies();
            $reserve = $rest->firstReserve();
            $needed = $used + $reserve;
            $stock = $this->stockOf($port, $owner, $reserved);
            $full = $supplies->refuel($stock, $needed, max($needed, $used + $rest->firstTopUp()));
            if ($rest !== $route && $port instanceof Planet) {
                $amounts = $full->refueledSince($supplies);
                $missing = $full->withoutCargo($this->laterCargo($rest->legs, $ships, $drives, $rest->reserve))->fly($needed)->missing();
                $refuels[] = new StopRefuel($port, $amounts, $missing === []
                    ? min(array_map(static fn (string $type): int => $stock[$type] - $amounts[$type], array_keys($stock)))
                    : -max($missing));
            }
            // Wo etwas fehlt, wartet die Flotte, bis es da ist.
            $supplies = $full->fly($used)->withoutDebt();
            $port = $rest->first()->target;
            $reserved = [];
        }

        return $route->withSupplyUse($supplies->cargoUsedSince($before), $supplies->fly($reserve)->cargoUsedSince($supplies), $refuels);
    }

    /**
     * Ob Verbrauch und Reserve in die Tanks passen, unabhängig vom Bestand. T-328: Was darüber liegt, darf die Fracht der Transporter
     * decken.
     *
     * @param iterable<Ship> $ships
     * @param bool           $countContents T-295: Ein überfüllter Tank (alte Spielstände) reicht weiter als seine Größe
     *
     * @throws FlightOutOfRangeException
     */
    public function assertInRange(iterable $ships, Drives $drives, int $supplies, int $reserve = 0, bool $countContents = true): void
    {
        $total = $supplies + $reserve;
        $fleet = FleetSupplies::of($ships, $drives);
        $missing = ($countContents ? $fleet->refuel(null, $total)->fly($total) : $fleet->withoutCargo($this->cargoNeed($ships, $drives, $total)))->missing();
        if ($missing === []) {
            return;
        }
        foreach ($ships as $ship) {
            $capacity = $drives->tankTicks($ship->getType());
            if ($total > ($countContents ? max($capacity, $ship->getTankTicks()) : $capacity)) {
                throw new FlightOutOfRangeException($ship->getType(), $total, $capacity, $reserve, $fleet->hasCargo() ? $missing : []);
            }
        }
    }

    /**
     * Prüft und füllt dann die Tanks. Zuerst bekommt jedes Schiff, was es für Verbrauch und Reserve braucht. Danach
     * wird, soweit der Bestand reicht, bis `levelFor()` aufgefüllt oder ganz voll.
     *
     * @param iterable<Ship> $ships
     * @param int            $laterCargo siehe `assertCovered()`
     * @param int            $wayBack Verbrauch zurück zum Abflugort oder für weitere Etappen (T-307). Ohne ihn startet der Flug trotzdem
     */
    public function fillForDeparture(
        iterable $ships,
        Planet|SolarSystem|null $port,
        Player $owner,
        int $supplies,
        int $reserve = 0,
        int $wayBack = 0,
        bool $full = false,
        int $laterCargo = 0,
    ): void {
        $this->fillForFlight($ships, $port, $owner, $supplies, $reserve, $laterCargo);

        $source = $this->ownPort($port, $owner);
        if ($source === null) {
            return;
        }
        $drives = $this->drives->drivesOf($owner);
        foreach ($ships as $ship) {
            $capacity = $drives->tankTicks($ship->getType());
            $this->stock->fillTank($source, $ship, $full ? $capacity : min($capacity, $this->levelFor($ship, $supplies, $reserve, $wayBack)));
        }
    }

    /** T-306: Bergen am Liegeplatz braucht einen Tick und den Heimweg, getankt wird für 48 Ticks. */
    public function fillForSalvage(Ship $ship, Planet|SolarSystem|null $port, Player $owner, int $reserve): void
    {
        $this->fillForFlight([$ship], $port, $owner, 1, $reserve);

        $source = $this->ownPort($port, $owner);
        if ($source !== null) {
            $capacity = $this->drives->drivesOf($owner)->tankTicks($ship->getType());
            $this->stock->fillTank($source, $ship, min($capacity, self::SALVAGE_TICKS + $reserve));
        }
    }

    /**
     * T-306: Was zum Auffüllen noch aus dem Bestand kommt, für alle Schiffe zusammen.
     *
     * @param iterable<Ship> $ships
     */
    public function demandOf(iterable $ships, Player $owner, ResourceType $type, int $supplies, int $reserve, int $wayBack): int
    {
        $drives = $this->drives->drivesOf($owner);
        $demand = 0;
        foreach ($ships as $ship) {
            $level = min($drives->tankTicks($ship->getType()), $this->levelFor($ship, $supplies, $reserve, $wayBack));
            $demand += max(0, $level - $ship->getSupply($type));
        }

        return $demand;
    }

    /** Verbrauch, der längere der beiden Rückwege und bei Bergungsschiffen die Arbeit am Ziel. */
    private function levelFor(Ship $ship, int $supplies, int $reserve, int $wayBack): int
    {
        return $supplies + max($reserve, $wayBack) + ($ship->getType()->isSalvage() ? self::SALVAGE_TICKS : 0);
    }

    /**
     * T-294: Prüft und füllt nur, was Flug und Reserve brauchen (beim Kolonieschiff ginge der Rest verloren).
     *
     * @param iterable<Ship> $ships
     */
    public function fillForFlight(iterable $ships, Planet|SolarSystem|null $port, Player $owner, int $supplies, int $reserve = 0, int $laterCargo = 0): void
    {
        $this->assertCovered($ships, $port, $owner, $supplies, $reserve, $laterCargo);

        $source = $this->ownPort($port, $owner);
        if ($source === null) {
            return;
        }
        $drives = $this->drives->drivesOf($owner);
        foreach ($ships as $ship) {
            $this->stock->fillTank($source, $ship, min($drives->tankTicks($ship->getType()), $supplies + $reserve));
        }
    }

    /**
     * @param array<string, int> $reserved
     *
     * @return array<string, int> ResourceType-Wert => Menge zum Tanken, leer an fremden und freien Planeten
     */
    public function stockOf(Planet|SolarSystem|null $port, Player $owner, array $reserved = []): array
    {
        $stock = [];
        foreach ($this->ownPort($port, $owner) === null ? [] : Ship::TANK_RESOURCES as $type) {
            $stock[$type->value] = max(0, $port->getResourceAmount($type) - ($reserved[$type->value] ?? 0));
        }

        return $stock;
    }

    /** Fremde und freie Planeten und der Rand eines Systems (T-333) geben nichts ab. */
    private function ownPort(Planet|SolarSystem|null $port, Player $owner): ?Planet
    {
        return $port instanceof Planet && $port->isOwnedBy($owner) ? $port : null;
    }
}
