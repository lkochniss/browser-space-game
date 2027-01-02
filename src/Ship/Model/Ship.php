<?php

declare(strict_types=1);

namespace App\Ship\Model;

use App\Common\Doctrine\Type\ShipIdType;
use App\Fleet\Model\Fleet;
use App\POI\Model\SpaceStation;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Exception\ShipCargoOverflowException;
use App\Ship\Repository\ShipRepository;
use App\Ship\ValueObject\PropulsionType;
use App\Ship\ValueObject\SalvageLimit;
use App\Ship\ValueObject\ShipCargo;
use App\Ship\ValueObject\ShipClass;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ShipRepository::class)]
#[ORM\Table(name: 'ships')]
class Ship
{
    /** T-287: Was der Tank fasst, je Tick Bergung wird von jedem 1 verbraucht, im Flug nach `Fleet::getUsedSupplies()`. */
    public const TANK_RESOURCES = [ResourceType::WATER, ResourceType::FOOD, ResourceType::OXYGEN];

    /**
     * Nur geschrieben: die Tankgröße kommt aus `Drives::tankTicks()`. Die Spalte bleibt, weil sie in
     * alten Spielständen (dort 30) NOT NULL ist.
     */
    #[ORM\Column(name: 'supply_capacity', type: 'integer')]
    private int $supplyCapacity;

    /**
     * T-295: Wird nicht mehr ausgewertet, es zählt die Forschung des Spielers (`DriveService`). Die Spalte
     * bleibt, weil sie in alten Spielständen NOT NULL ist.
     */
    #[ORM\Column(name: 'propulsion', type: 'string', length: 16, enumType: PropulsionType::class)]
    private PropulsionType $propulsion = PropulsionType::HYDROGEN;

    /**
     * Wo das Schiff aktuell ist. NULL = unterwegs (T-017 Flotte-Movement).
     * In T-012 ist der Wert nach Build immer der Build-Planet (= Heimat).
     */
    #[ORM\ManyToOne(targetEntity: Planet::class)]
    #[ORM\JoinColumn(name: 'planet_id', referencedColumnName: 'id', nullable: true)]
    private ?Planet $planet = null;

    /**
     * T-213: Planet, auf dem die Besatzung gebunden ist (Bau-Planet). Bleibt gleich,
     * egal wo das Schiff liegt.
     */
    #[ORM\ManyToOne(targetEntity: Planet::class)]
    #[ORM\JoinColumn(name: 'home_planet_id', referencedColumnName: 'id', nullable: true)]
    private ?Planet $homePlanet = null;

    /** T-361: So viele der Besatzung sind am Heimatplaneten gebunden, wenn es nach einem Umzug nicht alle sind. NULL: alle. */
    #[ORM\Column(name: 'population_bound', type: 'integer', nullable: true)]
    private ?int $populationBound = null;

    /**
     * T-015b: Schiff kann an Planet ODER an SpaceStation docken (XOR — beide
     * gleichzeitig nicht zulässig). NULL = nicht an Station; siehe `dockAtStation`.
     */
    #[ORM\ManyToOne(targetEntity: SpaceStation::class)]
    #[ORM\JoinColumn(name: 'station_id', referencedColumnName: 'id', nullable: true)]
    private ?SpaceStation $station = null;

    /**
     * Wallclock-Build wie bei Buildings (T-062). NULL = sofort fertig (Test-Fixture).
     */
    #[ORM\Column(name: 'finished_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $finishedAt = null;

    /**
     * T-017: Schiff in genau einer Fleet (Doc-Vorgabe). NULL = nicht in Fleet
     * (frisch gebaut, noch nicht zugewiesen).
     */
    #[ORM\ManyToOne(targetEntity: Fleet::class, inversedBy: 'ships')]
    #[ORM\JoinColumn(name: 'fleet_id', referencedColumnName: 'id', nullable: true)]
    private ?Fleet $fleet = null;

    /**
     * T-178: Cargo (volume-based). Jedes Schiff hat Cargo, Capacity über
     * `cargoVolumeCapacity` (m³). Items belegen Volume via `ResourceVolumeConfig`.
     */
    #[ORM\Embedded(class: ShipCargo::class, columnPrefix: 'cargo_')]
    private ShipCargo $cargo;

    /**
     * T-016 Salvage-Action State (nur SALVAGE-Schiffe).
     * NULL = kein Salvage aktiv.
     * Pro Tick rechnet SalvageProcessor `now - salvage_last_tick_at` × Rate
     * und extrahiert aus dem Target-POI in den Cargo. Stop-Conditions: Field
     * leer ODER Schiff-Cargo voll → State wird gecleart.
     */
    #[ORM\Column(name: 'salvage_target_poi_id', type: 'string', length: 36, nullable: true)]
    private ?string $salvageTargetPoiId = null;

    #[ORM\Column(name: 'salvage_resource_type', type: 'string', length: 32, nullable: true)]
    private ?string $salvageResourceType = null;

    #[ORM\Column(name: 'salvage_last_tick_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $salvageLastTickAt = null;

    /** T-405: So viele Einheiten darf die Bergung noch holen, NULL: keine Mengengrenze. */
    #[ORM\Column(name: 'salvage_amount_left', type: 'integer', nullable: true)]
    private ?int $salvageAmountLeft = null;

    /** T-405: Bis zu dieser Spielzeit wird geborgen, NULL: keine Zeitgrenze. */
    #[ORM\Column(name: 'salvage_until', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $salvageUntil = null;

    /** T-397: Feld eines Pendelauftrags, NULL: das Schiff pendelt nicht. Das Feld kann inzwischen leer und gelöscht sein. */
    #[ORM\Column(name: 'shuttle_field_id', type: 'string', length: 36, nullable: true)]
    private ?string $shuttleFieldId = null;

    /** T-397: Planet, auf den das Pendeln die Fracht bringt. */
    #[ORM\Column(name: 'shuttle_planet_id', type: 'string', length: 36, nullable: true)]
    private ?string $shuttlePlanetId = null;

    /**
     * T-294: Vorräte und Baumaterial für eine Kolonie, getrennt von Fracht und Tank.
     *
     * @var array<string, int>|null ResourceType-Wert => Menge
     */
    #[ORM\Column(name: 'colony_supplies', type: 'json', nullable: true)]
    private ?array $colonySupplies = null;

    /**
     * T-102 Combat-Klasse. NULL für non-combat (Spezial-Schiffe via ShipType).
     * Wenn gesetzt liefert `ShipBlueprintRegistry` Stats (hp/damage/shield/etc).
     */
    #[ORM\Column(name: 'ship_class', type: 'string', length: 32, enumType: ShipClass::class, nullable: true)]
    private ?ShipClass $shipClass = null;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: ShipIdType::NAME)]
        private ShipId $id,

        #[ORM\Column(type: 'string', length: 32, enumType: ShipType::class)]
        private ShipType $type,

        /**
         * Pop-Slots, die durch dieses Schiff dauerhaft auf seinem Heimatplaneten
         * gebunden sind. Wird bei Schiff-Death komplett verloren (T-012-Decision).
         */
        #[ORM\Column(name: 'population_assigned', type: 'integer')]
        private int $populationAssigned,

        #[ORM\Column(name: 'supply_water', type: 'integer')]
        private int $supplyWater = 0,

        #[ORM\Column(name: 'supply_food', type: 'integer')]
        private int $supplyFood = 0,

        #[ORM\Column(name: 'supply_oxygen', type: 'integer')]
        private int $supplyOxygen = 0,

        /**
         * T-178 Cargo-Volume-Cap (m³). Wird beim Build via
         * `StargateBonuses::cargoVolume` gesetzt (T-279) — jedes Schiff hat
         * jetzt Cargo (auch Non-Transport), nur unterschiedliche Größen.
         */
        #[ORM\Column(name: 'cargo_volume_capacity', type: 'integer')]
        private int $cargoVolumeCapacity = 0,

    ) {
        $this->cargo = ShipCargo::empty();
        $this->supplyCapacity = $type->getRangeTicks();
    }

    public function getId(): ShipId
    {
        return $this->id;
    }

    public function getType(): ShipType
    {
        return $this->type;
    }

    public function getPlanet(): ?Planet
    {
        return $this->planet;
    }

    /**
     * Der erste Planet (Bau) wird zum Heimatplaneten der Besatzung.
     */
    public function setPlanet(?Planet $planet): void
    {
        $this->planet = $planet;
        $this->homePlanet ??= $planet;
    }

    public function getHomePlanet(): ?Planet
    {
        return $this->homePlanet;
    }

    /** T-361: Der Heimatplanet ist ausgestorben, die Besatzung gehört jetzt zu diesem. Die Bindung von `$bound` bucht der StockLedger. */
    public function moveHome(?Planet $planet, int $bound): void
    {
        $this->homePlanet = $planet;
        $this->populationBound = $bound;
    }

    /** Der Spieler der Flotte, sonst der des Heimatplaneten. */
    public function getOwner(): ?Player
    {
        return $this->fleet?->getPlayer() ?? $this->homePlanet?->getPlayer();
    }

    /**
     * T-342: Kopie zum Durchrechnen einer Bergung, mit eigener Fracht. Flotte und Planet sind die echten, kennen die Kopie aber
     * nicht. Doctrine verwaltet sie nicht: nicht persistieren.
     */
    public function detachedCopy(): self
    {
        $copy = clone $this;
        $copy->cargo = clone $this->cargo;

        return $copy;
    }

    public function isDocked(): bool
    {
        return $this->planet !== null || $this->station !== null;
    }

    public function getStation(): ?SpaceStation
    {
        return $this->station;
    }

    /**
     * T-015b: Wechselt Dock von Planet → Station. Setzt planet=null + station=$station.
     * `null` = undock (Schiff in Transit).
     */
    public function setStation(?SpaceStation $station): void
    {
        $this->station = $station;
        if ($station !== null) {
            $this->planet = null;
        }
    }

    /** T-361: Stellen, die die Besatzung am Heimatplaneten belegt. Nur so viele gibt das Schiff dort wieder frei. */
    public function getPopulationBound(): int
    {
        return $this->populationBound ?? $this->populationAssigned;
    }

    public function getPopulationAssigned(): int
    {
        return $this->populationAssigned;
    }

    /** T-287: Bestand im Tank, getrennt von der Fracht. */
    public function getSupply(ResourceType $type): int
    {
        return match ($type) {
            ResourceType::WATER => $this->supplyWater,
            ResourceType::FOOD => $this->supplyFood,
            ResourceType::OXYGEN => $this->supplyOxygen,
            default => 0,
        };
    }

    /** T-287: So viel hat das Schiff von Wasser, Nahrung und Sauerstoff mindestens im Tank: Ticks, die es bergen kann. */
    public function getTankTicks(): int
    {
        return min($this->supplyWater, $this->supplyFood, $this->supplyOxygen);
    }

    /** Nur für den StockLedger. Die Tankgröße hängt am Spieler (T-301), `ShipTankService` hält sie ein. */
    public function setSupplies(int $water, int $food, int $oxygen): void
    {
        $this->supplyWater = max(0, $water);
        $this->supplyFood = max(0, $food);
        $this->supplyOxygen = max(0, $oxygen);
    }

    /** Nur für den StockLedger. T-295: von jedem mindestens so viel, auch über die Tankgröße hinaus. */
    public function overfillSupplies(int $level): void
    {
        $this->supplyWater = max($this->supplyWater, $level);
        $this->supplyFood = max($this->supplyFood, $level);
        $this->supplyOxygen = max($this->supplyOxygen, $level);
    }

    /** @return array<string, int> ResourceType-Wert => Menge */
    public function getColonySupplies(): array
    {
        return $this->colonySupplies ?? [];
    }

    public function getColonySupply(ResourceType $type): int
    {
        return $this->colonySupplies[$type->value] ?? 0;
    }

    /** Nur für den StockLedger. */
    public function setColonySupply(ResourceType $type, int $amount): void
    {
        $supplies = [...$this->getColonySupplies(), $type->value => $amount];
        $this->colonySupplies = array_filter($supplies, static fn (int $left): bool => $left > 0) ?: null;
    }

    public function getFinishedAt(): ?DateTimeImmutable
    {
        return $this->finishedAt;
    }

    public function setFinishedAt(?DateTimeImmutable $finishedAt): void
    {
        $this->finishedAt = $finishedAt;
    }

    public function isReady(?DateTimeImmutable $now = null): bool
    {
        if ($this->finishedAt === null) {
            return true;
        }
        if ($now === null) {
            return false;
        }

        return $this->finishedAt <= $now;
    }

    public function getCargo(): ShipCargo
    {
        return $this->cargo;
    }

    public function getCargoVolumeCapacity(): int
    {
        return $this->cargoVolumeCapacity;
    }

    /** T-279: Der Laderaum wächst nur. */
    public function enlargeHold(int $capacity): void
    {
        $this->cargoVolumeCapacity = max($this->cargoVolumeCapacity, $capacity);
    }

    public function getCargoVolumeUsed(): int
    {
        return $this->cargo->usedVolume();
    }

    public function getCargoVolumeFree(): int
    {
        return max(0, $this->cargoVolumeCapacity - $this->getCargoVolumeUsed());
    }

    public function isTransport(): bool
    {
        return $this->type->isTransport();
    }

    /**
     * T-178 Max einlegbare Resource-Quantity gegeben aktueller Volume-Belegung.
     * Analog `Planet::maxAddableQuantity`.
     */
    public function maxAddableResource(ResourceType $type, int $quantity): int
    {
        if ($quantity <= 0) {
            return 0;
        }
        $multi = \App\Resource\Service\ResourceVolumeConfig::getMultiForResource($type);
        if ($multi <= 0) {
            return $quantity;
        }
        $maxByVolume = (int) floor($this->getCargoVolumeFree() / $multi);

        return min($quantity, max(0, $maxByVolume));
    }

    /**
     * T-178 Max einlegbare Pop-Anzahl.
     */
    public function maxAddablePop(int $quantity): int
    {
        if ($quantity <= 0) {
            return 0;
        }
        $multi = \App\Resource\Service\ResourceVolumeConfig::getPopMulti();
        $maxByVolume = (int) floor($this->getCargoVolumeFree() / $multi);

        return min($quantity, max(0, $maxByVolume));
    }

    /**
     * T-178 Volume-Cap-Check für Resource-Load: berechnet m³ aus
     * `amount × ResourceVolumeConfig::getMultiForResource`.
     */
    public function canAddResource(ResourceType $type, int $amount): bool
    {
        if ($amount <= 0) {
            return true;
        }
        $needed = (int) ceil(
            $amount * \App\Resource\Service\ResourceVolumeConfig::getMultiForResource($type),
        );

        return $needed <= $this->getCargoVolumeFree();
    }

    /**
     * T-178 Volume-Cap-Check für Pop-Load (Pop-Multi = 10 m³/Person).
     */
    public function canAddPop(int $amount): bool
    {
        if ($amount <= 0) {
            return true;
        }
        $needed = (int) ceil(
            $amount * \App\Resource\Service\ResourceVolumeConfig::getPopMulti(),
        );

        return $needed <= $this->getCargoVolumeFree();
    }

    public function loadResourceCargo(ResourceType $type, int $amount): void
    {
        if (!$this->canAddResource($type, $amount)) {
            $needed = (int) ceil(
                $amount * \App\Resource\Service\ResourceVolumeConfig::getMultiForResource($type),
            );
            throw new ShipCargoOverflowException($this->id, $needed, $this->getCargoVolumeFree());
        }
        $this->cargo->loadResource($type, $amount);
    }

    public function unloadResourceCargo(ResourceType $type, int $amount): void
    {
        $this->cargo->unloadResource($type, $amount);
    }

    /**
     * @param PlanetId|null $origin Planet, an dem die Passagiere gebunden sind (NULL = Station)
     */
    public function loadPopCargo(int $amount, ?PlanetId $origin = null): void
    {
        if (!$this->canAddPop($amount)) {
            $needed = (int) ceil(
                $amount * \App\Resource\Service\ResourceVolumeConfig::getPopMulti(),
            );
            throw new ShipCargoOverflowException($this->id, $needed, $this->getCargoVolumeFree());
        }
        $this->cargo->loadPop($amount, $origin === null ? null : (string) $origin);
    }

    /**
     * @return array<string, int> die ausgestiegenen gebundenen Passagiere je Heimatplanet
     */
    public function unloadPopCargo(int $amount, ?PlanetId $firstOrigin = null): array
    {
        return $this->cargo->unloadPop($amount, $firstOrigin === null ? null : (string) $firstOrigin);
    }

    public function getFleet(): ?Fleet
    {
        return $this->fleet;
    }

    public function setFleet(?Fleet $fleet): void
    {
        $this->fleet = $fleet;
    }

    public function getSalvageTargetPoiId(): ?string
    {
        return $this->salvageTargetPoiId;
    }

    public function getSalvageResourceType(): ?ResourceType
    {
        if ($this->salvageResourceType === null) {
            return null;
        }

        return ResourceType::from($this->salvageResourceType);
    }

    public function getSalvageLastTickAt(): ?DateTimeImmutable
    {
        return $this->salvageLastTickAt;
    }

    public function isSalvaging(): bool
    {
        return $this->salvageTargetPoiId !== null;
    }

    public function getSalvageAmountLeft(): ?int
    {
        return $this->salvageAmountLeft;
    }

    public function getSalvageUntil(): ?DateTimeImmutable
    {
        return $this->salvageUntil;
    }

    /** T-405: Zieht Geborgenes von der Mengengrenze ab. */
    public function useSalvageAmount(int $amount): void
    {
        if ($this->salvageAmountLeft !== null) {
            $this->salvageAmountLeft = max(0, $this->salvageAmountLeft - $amount);
        }
    }

    public function startSalvage(string $poiId, ResourceType $resource, DateTimeImmutable $now, ?SalvageLimit $limit = null): void
    {
        $this->salvageAmountLeft = $limit?->amount;
        $this->salvageUntil = $limit?->hours === null ? null : $now->modify(sprintf('+%d seconds', $limit->hours * 3600));
        $this->salvageTargetPoiId = $poiId;
        $this->salvageResourceType = $resource->value;
        $this->salvageLastTickAt = $now;
    }

    public function updateSalvageTick(DateTimeImmutable $now): void
    {
        $this->salvageLastTickAt = $now;
    }

    public function stopSalvage(): void
    {
        $this->salvageTargetPoiId = null;
        $this->salvageResourceType = null;
        $this->salvageLastTickAt = null;
        $this->salvageAmountLeft = null;
        $this->salvageUntil = null;
    }

    public function isShuttling(): bool
    {
        return $this->shuttleFieldId !== null;
    }

    public function getShuttleFieldId(): ?string
    {
        return $this->shuttleFieldId;
    }

    public function getShuttlePlanetId(): ?string
    {
        return $this->shuttlePlanetId;
    }

    /** T-397: Die Regeln stehen in `SalvageShuttleProcessor`. */
    public function startShuttle(string $fieldId, string $planetId): void
    {
        $this->shuttleFieldId = $fieldId;
        $this->shuttlePlanetId = $planetId;
    }

    public function endShuttle(): void
    {
        $this->shuttleFieldId = null;
        $this->shuttlePlanetId = null;
    }

    public function getShipClass(): ?ShipClass
    {
        return $this->shipClass;
    }

    public function setShipClass(?ShipClass $class): void
    {
        $this->shipClass = $class;
    }

    public function isCombatShip(): bool
    {
        return $this->shipClass !== null;
    }

    /**
     * T-102 + T-104a Captain-Permadeath. Prefers ShipClass-Pod-Chance (Combat)
     * über ShipType-Stub (legacy = 0 für alle existing types).
     */
    public function getEscapePodSurvivalChance(): int
    {
        if ($this->shipClass !== null) {
            return $this->shipClass->getEscapePodSurvivalChance();
        }

        return $this->type->getEscapePodSurvivalChance();
    }

    /**
     * T-103, T-392: Hülle eines beschädigten Schiffs, NULL: volle Hülle. Bleibt nach dem Kampf, bis eine
     * Reparatur fertig ist. Schiff stirbt bei HP <= 0.
     */
    #[ORM\Column(name: 'battle_current_hp', type: 'integer', nullable: true)]
    private ?int $battleCurrentHp = null;

    public function getBattleCurrentHp(): ?int
    {
        return $this->battleCurrentHp;
    }

    public function setBattleCurrentHp(?int $hp): void
    {
        $this->battleCurrentHp = $hp === null ? null : max(0, $hp);
        $this->repairFinishedAt = null;
    }

    /** T-392: Ende der laufenden oder zuletzt fertigen Reparatur. */
    #[ORM\Column(name: 'repair_finished_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $repairFinishedAt = null;

    public function getRepairFinishedAt(): ?DateTimeImmutable
    {
        return $this->repairFinishedAt;
    }

    public function isUnderRepair(DateTimeImmutable $now): bool
    {
        return $this->repairFinishedAt !== null && $this->repairFinishedAt > $now;
    }

    /**
     * Die Hülle zum Zeitpunkt `$now`, NULL: voll. Eine fertige Reparatur zählt ohne Buchung durch den Tick,
     * darum ist ein langer Zeitsprung dasselbe wie viele kurze.
     */
    public function getHullDamagedTo(DateTimeImmutable $now): ?int
    {
        return $this->repairFinishedAt !== null && $this->repairFinishedAt <= $now ? null : $this->battleCurrentHp;
    }

    public function startRepair(DateTimeImmutable $finishedAt): void
    {
        $this->repairFinishedAt = $finishedAt;
    }

    /** Nur wenn die Werft verloren geht: der Schaden bleibt, die Rohstoffe sind weg. */
    public function dropRepair(DateTimeImmutable $at): void
    {
        if ($this->isUnderRepair($at)) {
            $this->repairFinishedAt = null;
        }
    }
}
