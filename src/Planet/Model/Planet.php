<?php

declare(strict_types=1);

namespace App\Planet\Model;

use App\Building\Model\Building;
use App\Building\Model\BuildOrder;
use App\Building\ValueObject\BuildingType;
use App\Building\ValueObject\BuildJob;
use App\Common\Doctrine\Type\PlanetIdType;
use App\Common\ValueObject\Rounding;
use App\Planet\Exception\BulkStorageLimitException;
use App\Planet\Exception\InvalidBulkSharesException;
use App\Planet\Exception\InvalidStorageLimitException;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\CargoLanding;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetSize;
use App\Planet\ValueObject\PlanetType;
use App\Player\Model\Player;
use App\Resource\Model\Resource;
use App\Resource\Model\ResourceDeposit;
use App\Resource\Service\ResourceVolumeConfig;
use App\Resource\ValueObject\ProductionPause;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\SolarSystem\Model\SolarSystem;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use OutOfBoundsException;

#[ORM\Entity(repositoryClass: PlanetRepository::class)]
#[ORM\Table(name: 'planets')]
class Planet
{
    public const BASE_POPULATION_CAP = 100;

    /** T-357: Anteil von Eisenerz am Schüttgutlager, solange der Spieler nichts verteilt hat. */
    private const START_IRON_SHARE = 55;

    /** T-318: Hat der Claim früher auf jeder Heimat gesetzt, ist also keine Wahl des Spielers. */
    private const LEGACY_HOME_LIMITS = [ResourceType::IRON_ORE->value => 35];

    /** T-292: Vorgabe für Uranerz der Heimat vor T-357, nur noch zum Umrechnen alter Werte. */
    private const LEGACY_HOME_URANIUM_LIMIT = 4;

    /** T-339: Vorgabe je kleinem Vorkommen vor T-357, nur noch zum Umrechnen alter Werte. */
    private const LEGACY_SMALL_DEPOSIT_LIMIT = 16;

    /** T-319: Zusätzliche Bauplätze des Heimatplaneten. */
    private const HOME_SLOT_BONUS = 4;

    /** T-340: Mehr Durchsatz aller Raffinerien je Stufe des Industriekomplexes. */
    private const INDUSTRY_BONUS_PER_LEVEL = 0.25;

    /** @var Collection<int, Building> */
    #[ORM\OneToMany(
        targetEntity: Building::class,
        mappedBy: 'planet',
        cascade: ['persist', 'remove'],
        orphanRemoval: true,
    )]
    private Collection $buildings;

    /** @var Collection<int, BuildOrder> T-365: wartende Bauaufträge in Startreihenfolge */
    #[ORM\OneToMany(
        targetEntity: BuildOrder::class,
        mappedBy: 'planet',
        cascade: ['persist', 'remove'],
        orphanRemoval: true,
    )]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $buildOrders;

    /** @var Collection<int, Resource> */
    #[ORM\OneToMany(
        targetEntity: Resource::class,
        mappedBy: 'planet',
        cascade: ['persist', 'remove'],
        orphanRemoval: true,
    )]
    private Collection $resources;

    /** @var Collection<int, ResourceDeposit> */
    #[ORM\OneToMany(
        targetEntity: ResourceDeposit::class,
        mappedBy: 'planet',
        cascade: ['persist', 'remove'],
        orphanRemoval: true,
    )]
    private Collection $resourceDeposits;

    #[ORM\Embedded(class: Population::class, columnPrefix: 'population_')]
    private Population $population;

    #[ORM\ManyToOne(targetEntity: SolarSystem::class, inversedBy: 'planets')]
    #[ORM\JoinColumn(name: 'solar_system_id', referencedColumnName: 'id', nullable: true)]
    private ?SolarSystem $solarSystem = null;

    /**
     * T-081: Anti-Crush-Foundation. Wird bei `ClaimStartPlanetCommandService`
     * für den Onboarding-Start-Planet auf `true` gesetzt. Aktiviert in
     * Folge-Tickets (T-081b/T-103/T-080): Pop-Loss-Cap, Resource-Vault,
     * Shield-Cooldown, Abandon-Block (T-101b).
     */
    #[ORM\Column(name: 'is_home_planet', type: 'boolean', options: ['default' => false])]
    private bool $isHomePlanet = false;

    /**
     * T-257: Vom Spieler gesetzte Grenzen in Prozent der Lagerart. Ohne Eintrag gilt
     * `StorageKind::getDefaultLimitPercent()`. T-357: Schüttgut steht hier ganz oder gar nicht, nur alte
     * Spielstände haben einzelne Werte (`getBulkShares()`).
     *
     * @var array<string, int>|null ResourceType-Wert => Prozent
     */
    #[ORM\Column(name: 'storage_limits', type: 'json', nullable: true)]
    private ?array $storageLimits = null;

    /** T-260: Ticks mit 0 Einwohnern, die bis zu neuen Siedlern schon gezählt sind. */
    #[ORM\Column(name: 'resettlement_wait_ticks', type: 'integer', nullable: true)]
    private ?int $resettlementWaitTicks = null;

    /** T-333: Umlaufbahn, 1 ist die innerste. Bestimmt den Weg zum Rand des Systems, NULL zählt als mittlere. */
    #[ORM\Column(name: 'orbit', type: 'integer', nullable: true)]
    private ?int $orbit = null;

    /**
     * T-338: Einmalig geschenkter Sauerstoff einer Kolonie, die vor dem Sauerstoffverbrauch gegründet wurde, sonst NULL.
     * Fehlt die Spalte, steht das Geschenk noch aus (`DemoSession`).
     */
    #[ORM\Column(name: 'oxygen_grant', type: 'integer', nullable: true)]
    private ?int $oxygenGrant = null;

    /** T-361: Seit wann die Kolonie ausgestorben ist. Der Planet ist dann frei. NULL: keine Ruine. */
    #[ORM\Column(name: 'ruined_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $ruinedAt = null;

    /** T-361: So viele volle Tage der Ruine sind schon verbucht. */
    #[ORM\Column(name: 'ruin_days', type: 'integer', nullable: true)]
    private ?int $ruinDays = null;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: PlanetIdType::NAME)]
        private PlanetId $id,

        #[ORM\ManyToOne(targetEntity: Player::class, inversedBy: 'planets')]
        #[ORM\JoinColumn(name: 'player_id', referencedColumnName: 'id', nullable: true)]
        private ?Player $player = null,

        #[ORM\Column(type: 'string', length: 32, enumType: PlanetType::class)]
        private PlanetType $type = PlanetType::TERRAN,

        #[ORM\Column(type: 'string', length: 32, enumType: PlanetSize::class)]
        private PlanetSize $size = PlanetSize::MEDIUM,
    ) {
        $this->buildings = new ArrayCollection();
        $this->buildOrders = new ArrayCollection();
        $this->resources = new ArrayCollection();
        $this->resourceDeposits = new ArrayCollection();
        $this->population = Population::empty(self::BASE_POPULATION_CAP);
    }

    public static function generatePlanet(
        PlanetId $id,
        PlanetType $type = PlanetType::TERRAN,
        PlanetSize $size = PlanetSize::MEDIUM,
    ): self {
        return new self($id, null, $type, $size);
    }

    /**
     * T-310: Kopie zum Durchrechnen. Alles, was ein Tick ändert, ist kopiert; Spieler und System sind die
     * echten, kennen die Kopie aber nicht. Doctrine verwaltet sie nicht: nicht persistieren.
     */
    public function detachedCopy(): self
    {
        $copy = clone $this;
        $copy->population = clone $this->population;
        $copyOf = static function (Building|Resource|ResourceDeposit $child) use ($copy): Building|Resource|ResourceDeposit {
            $child = clone $child;
            $child->setPlanet($copy);

            return $child;
        };
        $copy->buildings = new ArrayCollection(array_map($copyOf, $this->buildings->toArray()));
        $copy->buildOrders = new ArrayCollection($this->buildOrders->toArray());
        $copy->resources = new ArrayCollection(array_map($copyOf, $this->resources->toArray()));
        $copy->resourceDeposits = new ArrayCollection(array_map($copyOf, $this->resourceDeposits->toArray()));

        return $copy;
    }

    public function getId(): PlanetId
    {
        return $this->id;
    }

    public function getOrbit(): ?int
    {
        return $this->orbit;
    }

    public function getOxygenGrant(): ?int
    {
        return $this->oxygenGrant;
    }

    public function setOxygenGrant(int $amount): void
    {
        $this->oxygenGrant = $amount;
    }

    public function setOrbit(int $orbit): void
    {
        $this->orbit = $orbit;
    }

    public function getPlayer(): ?Player
    {
        return $this->player;
    }

    public function isOwnedBy(Player $player): bool
    {
        return $this->player?->getId()->equals($player->getId()) === true;
    }

    public function setPlayer(?Player $player): void
    {
        $this->player = $player;
    }

    /** @return Collection<int, Building> */
    public function getBuildings(): Collection
    {
        return $this->buildings;
    }

    public function addBuilding(Building $building, ?DateTimeImmutable $now = null): void
    {
        if (!$this->buildings->contains($building)) {
            $this->buildings->add($building);
            $building->setPlanet($this);
            $this->recalculatePopulationCap($now);
        }
    }

    /** @return list<BuildOrder> T-365: wartende Bauaufträge, der nächste zuerst */
    public function getBuildOrders(): array
    {
        return array_values($this->buildOrders->toArray());
    }

    public function addBuildOrder(BuildOrder $order): void
    {
        $this->buildOrders->add($order);
    }

    public function removeBuildOrder(BuildOrder $order): void
    {
        $this->buildOrders->removeElement($order);
    }

    public function clearBuildOrders(): void
    {
        $this->buildOrders->clear();
    }

    /** T-365: So viele Aufträge dieser Art warten für dieses Gebäude. */
    public function countWaiting(BuildJob $job, Building $building): int
    {
        return count(array_filter(
            $this->getBuildOrders(),
            static fn (BuildOrder $order): bool => $order->isFor($job, $building),
        ));
    }

    /** @return list<BuildingType> T-365: eingereihte Neubauten, sie zählen für Bauplätze und Einzigartigkeit schon als vorhanden */
    private function waitingBuilds(): array
    {
        $types = [];
        foreach ($this->buildOrders as $order) {
            if ($order->getJob() === BuildJob::BUILD) {
                $types[] = $order->getType();
            }
        }

        return $types;
    }

    /**
     * Zählt pro Gebäude `getEffectiveLevel($now)` (T-236). Mit $now=null gelten Buildings mit
     * `finishedAt` konservativ als noch in Arbeit.
     */
    public function recalculatePopulationCap(?DateTimeImmutable $now = null): void
    {
        $this->population->setCap($this->computePopulationCap($now));
    }

    /** Einwohnergrenze aus den Gebäuden, die zu dieser Zeit wirken. */
    public function computePopulationCap(?DateTimeImmutable $now = null): int
    {
        $bonus = 0;
        foreach ($this->buildings as $building) {
            $bonus += $building->getType()->getPopulationCapBonusPerLevel() * $building->getEffectiveLevel($now);
        }

        return self::BASE_POPULATION_CAP + $bonus;
    }

    /** @return Collection<int, Resource> */
    public function getResources(): Collection
    {
        return $this->resources;
    }

    public function addResource(Resource $resource): void
    {
        if (!$this->resources->contains($resource)) {
            $this->resources->add($resource);
            $resource->setPlanet($this);
        }
    }

    public function getResource(ResourceType $type): Resource
    {
        foreach ($this->resources as $resource) {
            if ($resource->getType() === $type) {
                return $resource;
            }
        }

        throw new OutOfBoundsException(
            sprintf('Resource of type "%s" not present on planet', $type->value)
        );
    }

    /**
     * T-227: Bestand eines Rohstoffs. Eine fehlende Bestandszeile zählt als 0; angelegt wird
     * sie erst beim ersten Buchen über den StockLedger.
     */
    public function getResourceAmount(ResourceType $type): int
    {
        foreach ($this->resources as $resource) {
            if ($resource->getType() === $type) {
                return $resource->getAmount();
            }
        }

        return 0;
    }

    public function ensureResource(ResourceType $type): Resource
    {
        foreach ($this->resources as $resource) {
            if ($resource->getType() === $type) {
                return $resource;
            }
        }

        $resource = Resource::generateEmptyResource($type);
        $this->addResource($resource);

        return $resource;
    }

    /** @return Collection<int, ResourceDeposit> */
    public function getResourceDeposits(): Collection
    {
        return $this->resourceDeposits;
    }

    public function addDeposit(ResourceDeposit $deposit): void
    {
        if (!$this->resourceDeposits->contains($deposit)) {
            $this->resourceDeposits->add($deposit);
            $deposit->setPlanet($this);
        }
    }

    public function getResourceDeposit(ResourceType $type): ResourceDeposit
    {
        foreach ($this->resourceDeposits as $deposit) {
            if ($deposit->getResourceType() === $type) {
                return $deposit;
            }
        }

        throw new OutOfBoundsException(
            sprintf('ResourceDeposit of type "%s" not present on planet', $type->value)
        );
    }

    public function getPopulation(): Population
    {
        return $this->population;
    }

    public function getSolarSystem(): ?SolarSystem
    {
        return $this->solarSystem;
    }

    public function setSolarSystem(?SolarSystem $system): void
    {
        $this->solarSystem = $system;
    }

    public function getType(): PlanetType
    {
        return $this->type;
    }

    public function getSize(): PlanetSize
    {
        return $this->size;
    }

    public function isHomePlanet(): bool
    {
        return $this->isHomePlanet;
    }

    /**
     * T-081: Markiert diesen Planeten als Heimat-Planet (Anti-Crush-Schutz).
     * Idempotent. Per-Player-Uniqueness wird in `ClaimStartPlanetCommandService`
     * sichergestellt — Domain-Methode selbst kennt keinen Player-Scope.
     */
    public function markAsHome(): void
    {
        $this->isHomePlanet = true;
    }

    /** T-361: Eine ausgestorbene Kolonie mit Resten, frei für jeden. Den Ablauf steuert `ColonyRuinService`. */
    public function isRuin(): bool
    {
        return $this->ruinedAt !== null;
    }

    public function becomeRuin(DateTimeImmutable $at): void
    {
        $this->ruinedAt = $at;
        $this->ruinDays = 0;
    }

    public function endRuin(): void
    {
        $this->ruinedAt = null;
        $this->ruinDays = null;
    }

    /** Volle Tage seit dem Aussterben, 0 ohne Ruine. */
    public function getRuinAge(DateTimeImmutable $now): int
    {
        return $this->ruinedAt === null ? 0 : max(0, intdiv($now->getTimestamp() - $this->ruinedAt->getTimestamp(), 86_400));
    }

    public function getRuinDays(): int
    {
        return $this->ruinDays ?? 0;
    }

    public function countRuinDay(): void
    {
        $this->ruinDays = $this->getRuinDays() + 1;
    }

    public function getResettlementWaitTicks(): int
    {
        return $this->resettlementWaitTicks ?? 0;
    }

    public function countResettlementWaitTick(): void
    {
        $this->resettlementWaitTicks = $this->getResettlementWaitTicks() + 1;
    }

    public function resetResettlementWait(): void
    {
        $this->resettlementWaitTicks = null;
    }

    /**
     * T-011: Höchste wirksame Stufe einer Raumwerft auf diesem Planeten (0 wenn keine).
     * Voraussetzungs-Check für Schiffsbau (T-012ff). Schiff-Klassen-Mark-Tier wird via T-102/T-128
     * gegen diesen Wert verglichen.
     */
    public function getShipyardLevel(?DateTimeImmutable $now = null): int
    {
        return $this->getHighestEffectiveLevel(BuildingType::SHIPYARD, $now);
    }

    public function hasShipyard(?DateTimeImmutable $now = null): bool
    {
        return $this->getShipyardLevel($now) > 0;
    }

    /**
     * T-013: Höchste wirksame Stufe eines PROBE_LAB auf diesem Planeten (0 wenn keine).
     * Voraussetzungs-Check für Sondenbau.
     */
    public function getProbeLabLevel(?DateTimeImmutable $now = null): int
    {
        return $this->getHighestEffectiveLevel(BuildingType::PROBE_LAB, $now);
    }

    public function hasProbeLab(?DateTimeImmutable $now = null): bool
    {
        return $this->getProbeLabLevel($now) > 0;
    }

    /** T-331: Der Heimatplanet zählt immer als Raumhafen. Sonst braucht es ein Gebäude, im Neubau zählt es noch nicht. */
    public function hasSpaceport(?DateTimeImmutable $now = null): bool
    {
        return $this->isHomePlanet || $this->getHighestEffectiveLevel(BuildingType::SPACEPORT, $now) > 0;
    }

    /** T-365: Ein fertiger Raumhafen, der auch bleibt: Ein wartender Abriss zählt wie ein laufender. */
    public function hasLastingSpaceport(?DateTimeImmutable $now = null): bool
    {
        foreach ($this->buildOrders as $order) {
            if ($order->getJob() === BuildJob::DEMOLISH && $order->getType() === BuildingType::SPACEPORT) {
                return false;
            }
        }

        return $this->hasSpaceport($now);
    }

    /** T-340: Steht hier eine Mine? Auch im Bau oder Abriss oder als Neubau eingereiht. */
    public function hasMine(): bool
    {
        foreach ($this->buildings as $building) {
            if ($building->getType()->isMine()) {
                return true;
            }
        }
        foreach ($this->waitingBuilds() as $type) {
            if ($type->isMine()) {
                return true;
            }
        }

        return false;
    }

    /** T-340: Durchsatz der Raffinerien durch den Industriekomplex, ohne ihn 1.0. Der Einsatz wächst mit. */
    public function getIndustryMultiplier(?DateTimeImmutable $now = null): float
    {
        return 1.0 + self::INDUSTRY_BONUS_PER_LEVEL * $this->getHighestEffectiveLevel(BuildingType::INDUSTRIAL_COMPLEX, $now);
    }

    public function getCargoLanding(?DateTimeImmutable $now = null): CargoLanding
    {
        return new CargoLanding($this->hasSpaceport($now));
    }

    /**
     * T-064b → T-172 Rename: Lokaler Bauzeit-Boost durch fertiges CONSTRUCTION_YARD.
     * Pro Level ×1.10 — multiplikativ mit T-064 Forschung + T-063 Planet-Type-Bonus.
     * Kein Yard → 1.0.
     */
    public function getConstructionYardSpeedMultiplier(?DateTimeImmutable $now = null): float
    {
        foreach ($this->buildings as $building) {
            if ($building->getType() !== BuildingType::CONSTRUCTION_YARD) {
                continue;
            }
            return pow(1.10, $building->getEffectiveLevel($now));
        }

        return 1.0;
    }

    /**
     * T-172: HQ-Level auf diesem Planeten (0 wenn kein HQ — sollte nicht passieren,
     * da ClaimStartPlanet HQ L1 auto-baut). Genutzt für Slot-Cap-Bonus und
     * Forschungs-Prereq-Checks (BuildingLevelPrerequisite).
     */
    public function getHqLevel(?DateTimeImmutable $now = null): int
    {
        foreach ($this->buildings as $building) {
            if ($building->getType() !== BuildingType::HQ) {
                continue;
            }
            return $building->getEffectiveLevel($now);
        }

        return 0;
    }

    /**
     * T-172: Effektiver Slot-Cap inkl. HQ-Bonus. PlanetSize bleibt der Hauptfaktor;
     * HQ liefert nur einen kleinen Bonus (capped via PlanetSize.getMaxHQSlotBonus).
     * T-319: Der Heimatplanet hat zusätzlich feste Plätze, damit die Raumwerft ohne Abriss passt.
     */
    public function getEffectiveBuildingSlotCap(?DateTimeImmutable $now = null): int
    {
        $base = $this->size->getBuildingSlotCap() + ($this->isHomePlanet ? self::HOME_SLOT_BONUS : 0);
        $hqLevel = $this->getHqLevel($now);
        if ($hqLevel <= 1) {
            return $base;
        }
        $bonus = min($hqLevel - 1, $this->size->getMaxHQSlotBonus());

        return $base + $bonus;
    }

    /**
     * T-018: Höchste wirksame Stufe eines TELESCOPE auf diesem Planeten (0 wenn keiner).
     * TelescopeDiscoveryProcessor summiert über alle Planeten des Players.
     */
    public function getTelescopeLevel(?DateTimeImmutable $now = null): int
    {
        return $this->getHighestEffectiveLevel(BuildingType::TELESCOPE, $now);
    }

    /**
     * T-171: belegte Building-Slots auf diesem Planeten (Σ getSlotSize() aller
     * existierenden Buildings — egal ob ready oder in Bau). Eingereihte Neubauten belegen ihre Plätze schon (T-365).
     */
    public function getBuildingSlotsUsed(): int
    {
        $sum = 0;
        foreach ($this->buildings as $b) {
            $sum += $b->getType()->getSlotSize();
        }
        foreach ($this->waitingBuilds() as $type) {
            $sum += $type->getSlotSize();
        }

        return $sum;
    }

    /**
     * T-171: prüft ob auf dem Planeten bereits eine Instanz dieses unique-Building-Type
     * existiert oder eingereiht ist (T-365). Nicht-unique Buildings: stets false.
     */
    public function hasBuildingOfType(BuildingType $type): bool
    {
        if (!$type->isUnique()) {
            return false;
        }
        foreach ($this->buildings as $b) {
            if ($b->getType() === $type) {
                return true;
            }
        }

        return in_array($type, $this->waitingBuilds(), true);
    }

    /** T-365: Bautempo durch das HQ dieses Planeten: je 5 Stufen 5 % mehr. */
    public function getHqSpeedMultiplier(?DateTimeImmutable $now = null): float
    {
        return 1.0 + 0.05 * intdiv($this->getHqLevel($now), 5);
    }

    /**
     * T-094 Bau-Queue: Anzahl gerade laufender Bau-/Upgrade-Jobs.
     * Definition: Building.finishedAt > $now (= !isReady). Ein neu gebautes ODER
     * gerade upgradetes Building zählt als aktiver Job, ein laufender Abriss ebenso (T-261).
     */
    public function countActiveBuildJobs(?DateTimeImmutable $now): int
    {
        if ($now === null) {
            return 0;
        }
        $count = 0;
        foreach ($this->buildings as $b) {
            if (!$b->isReady($now) || $b->getDemolishAt() > $now) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * T-025: Höchste wirksame Stufe eines RESEARCH_LAB auf diesem Planeten (0 wenn keiner).
     * StartResearchCommandService nutzt das maximum über alle Player-Planeten als Speed-Multiplier.
     */
    public function getResearchLabLevel(?DateTimeImmutable $now = null): int
    {
        return $this->getHighestEffectiveLevel(BuildingType::RESEARCH_LAB, $now);
    }

    /**
     * Höchste wirksame Stufe aller Gebäude eines Typs (`Building::getEffectiveLevel`), 0 wenn keines wirkt.
     */
    private function getHighestEffectiveLevel(BuildingType $type, ?DateTimeImmutable $now): int
    {
        $level = 0;
        foreach ($this->buildings as $building) {
            if ($building->getType() === $type) {
                $level = max($level, $building->getEffectiveLevel($now));
            }
        }

        return $level;
    }

    /**
     * T-257: Lagervolumen einer Art in m³: Grundlager plus Beiträge der Gebäude mit ihrer
     * wirksamen Stufe (T-236).
     */
    public function getStorageVolumeCapacity(StorageKind $kind, ?DateTimeImmutable $now = null): int
    {
        $capacity = $kind->getBaseVolume();
        foreach ($this->buildings as $building) {
            $capacity += $building->getStorageVolume($kind, $now);
        }

        return $capacity;
    }

    /**
     * T-257: Belegtes Volumen einer Lagerart in m³ (`ResourceVolumeConfig`). Bevölkerung
     * braucht nur Wohnraum und belegt kein Lager.
     */
    public function getStorageVolumeUsed(StorageKind $kind): int
    {
        $volume = 0.0;
        foreach ($this->resources as $resource) {
            if ($resource->getAmount() > 0 && $resource->getType()->getStorageKind() === $kind) {
                $volume += $resource->getAmount() * ResourceVolumeConfig::getMultiForResource($resource->getType());
            }
        }

        return (int) Rounding::ceil($volume);
    }

    public function getStorageVolumeFree(StorageKind $kind, ?DateTimeImmutable $now = null): int
    {
        return max(0, $this->getStorageVolumeCapacity($kind, $now) - $this->getStorageVolumeUsed($kind));
    }

    /**
     * Wie viele von `quantity` Einheiten noch in das Lager ihrer Art passen. T-357: Schüttgut höchstens bis zu seinem Anteil,
     * das gilt für jeden Zugang.
     */
    public function maxAddableQuantity(ResourceType $type, int $quantity, ?DateTimeImmutable $now = null): int
    {
        if ($quantity <= 0) {
            return 0;
        }
        $fits = min($quantity, $this->physicalRoom($type, $now));

        return $type->getStorageKind() === StorageKind::BULK ? min($fits, $this->limitRoom($type, $now)) : $fits;
    }

    /** So viele Einheiten passen ins freie Volumen der Lagerart, ohne Grenze oder Anteil. */
    public function physicalRoom(ResourceType $type, ?DateTimeImmutable $now = null): int
    {
        return (int) floor($this->getStorageVolumeFree($type->getStorageKind(), $now) / ResourceVolumeConfig::getMultiForResource($type));
    }

    private function limitRoom(ResourceType $type, ?DateTimeImmutable $now): int
    {
        return max(0, $this->getStorageLimitQuantity($type, $now) - $this->getResourceAmount($type));
    }

    /**
     * T-331: Wie viele von `quantity` Einheiten Fracht sich entladen lassen, ohne dass im Lager etwas verfällt.
     * Was beim Eintritt verloren geht, braucht keinen Platz.
     */
    public function getUnloadableQuantity(ResourceType $type, int $quantity, ?DateTimeImmutable $now = null): int
    {
        $landing = $this->getCargoLanding($now);
        if (!$landing->accepts($type)) {
            return 0;
        }
        $landed = $landing->landed($type, $quantity);
        $fits = $this->maxAddableQuantity($type, $landed, $now);

        return $fits === $landed ? $quantity : $landing->cargoFor($fits);
    }

    /**
     * T-240, T-341: So viel davon lädt eine Handelsroute jetzt ab. Passt nur ein Teil, gehen ohne Raumhafen nur ganze Lose, der Rest
     * wartet auf Platz. Die einzige Stelle für diese Regel: Laden, Abladen und Wartegrund fragen alle hier.
     */
    public function getRouteUnloadQuantity(ResourceType $type, int $quantity, ?DateTimeImmutable $now = null): int
    {
        $unloadable = $this->getUnloadableQuantity($type, $quantity, $now);

        return $unloadable < $quantity ? $this->getCargoLanding($now)->wholeLots($unloadable) : $quantity;
    }

    /**
     * T-257: Vom Spieler gesetzte Grenze, sonst die Vorgabe der Lagerart. T-357: Bei Schüttgut der Anteil aus `getBulkShares()`.
     */
    public function getStorageLimitPercent(ResourceType $type): int
    {
        $kind = $type->getStorageKind();

        return $kind === StorageKind::BULK
            ? $this->getBulkShares()[$type->value]
            : $this->storageLimits[$type->value] ?? $kind->getDefaultLimitPercent();
    }

    /** Vom Spieler gesetzt, bei Schüttgut: hat er das Lager verteilt? */
    public function hasCustomStorageLimit(ResourceType $type): bool
    {
        return $type->getStorageKind() === StorageKind::BULK
            ? $this->customBulkShares() !== []
            : isset($this->storageLimits[$type->value]);
    }

    /**
     * Nur für Lagerarten außer Schüttgut, dessen Anteile setzt `setBulkShares()`.
     *
     * @throws InvalidStorageLimitException
     * @throws BulkStorageLimitException
     */
    public function setStorageLimitPercent(ResourceType $type, int $percent): void
    {
        if ($type->getStorageKind() === StorageKind::BULK) {
            throw new BulkStorageLimitException($type);
        }
        if ($percent < 0 || $percent > 100) {
            throw new InvalidStorageLimitException($percent);
        }
        $this->storageLimits = [...$this->storageLimits ?? [], $type->value => $percent];
    }

    /**
     * T-357: Anteile aller Schüttgut-Stoffe am Schüttgutlager in Prozent, zusammen immer 100.
     *
     * Ohne Wahl des Spielers gilt die Startaufteilung. Einzelne Werte aus alten Spielständen werden beim Lesen umgerechnet: die
     * damals wirksamen Grenzen von Eisenerz, den Vorkommen und den gesetzten Stoffen, anteilig auf 100 gebracht.
     *
     * @return array<string, int> ResourceType-Wert => Prozent, in Enum-Reihenfolge
     */
    public function getBulkShares(): array
    {
        $custom = $this->customBulkShares();
        if ($custom === []) {
            return $this->startBulkShares();
        }

        $shares = [];
        foreach (StorageKind::BULK->getResources() as $type) {
            $counts = $type === ResourceType::IRON_ORE || $this->hasDeposit($type);
            $shares[$type->value] = $custom[$type->value] ?? ($counts ? $this->legacyBulkLimit($type) : 0);
        }
        $sum = array_sum($shares);

        return match ($sum) {
            100 => $shares,
            0 => $this->startBulkShares(),
            default => self::scaleToHundred($shares, $sum),
        };
    }

    /**
     * T-357: Verteilt das ganze Schüttgutlager neu. Bestände bleiben, auch über dem neuen Anteil.
     *
     * @param array<string, int> $percents ResourceType-Wert => Prozent, fehlende Schüttgut-Stoffe zählen als 0
     *
     * @throws InvalidBulkSharesException
     */
    public function setBulkShares(array $percents): void
    {
        $shares = array_fill_keys(array_map(static fn (ResourceType $type): string => $type->value, StorageKind::BULK->getResources()), 0);
        foreach ($percents as $value => $percent) {
            if (!isset($shares[$value]) || $percent < 0 || $percent > 100) {
                throw InvalidBulkSharesException::forEntry((string) $value, $percent);
            }
            $shares[$value] = $percent;
        }
        $sum = array_sum($shares);
        if ($sum !== 100) {
            throw InvalidBulkSharesException::forSum($sum);
        }
        $this->storageLimits = [...$this->storageLimits ?? [], ...$shares];
    }

    /** @return array<string, int> gespeicherte Werte für Schüttgut, leer ohne Wahl des Spielers */
    private function customBulkShares(): array
    {
        $custom = array_filter(
            $this->storageLimits ?? [],
            static fn (string $value): bool => ResourceType::from($value)->getStorageKind() === StorageKind::BULK,
            ARRAY_FILTER_USE_KEY,
        );

        return $this->isHomePlanet && $custom === self::LEGACY_HOME_LIMITS ? [] : $custom;
    }

    /** @return array<string, int> Eisenerz fest, der Rest zu gleichen Teilen an die übrigen Vorkommen, der Teilungsrest an die ersten */
    private function startBulkShares(): array
    {
        $shares = $others = [];
        foreach (StorageKind::BULK->getResources() as $type) {
            $shares[$type->value] = 0;
            if ($type !== ResourceType::IRON_ORE && $this->hasDeposit($type)) {
                $others[] = $type->value;
            }
        }
        if ($others === []) {
            return [...$shares, ResourceType::IRON_ORE->value => 100];
        }

        $shares[ResourceType::IRON_ORE->value] = self::START_IRON_SHARE;
        $left = 100 - self::START_IRON_SHARE;
        foreach ($others as $position => $value) {
            $shares[$value] = intdiv($left, count($others)) + ($position < $left % count($others) ? 1 : 0);
        }

        return $shares;
    }

    /** Vorgabe eines Schüttgut-Stoffs vor T-357 (T-262, T-292, T-339). */
    private function legacyBulkLimit(ResourceType $type): int
    {
        $small = [];
        if ($this->isHomePlanet) {
            $small[ResourceType::URANIUM_ORE->value] = self::LEGACY_HOME_URANIUM_LIMIT;
        } else {
            foreach ($this->type->getSmallDepositResources() as $resource) {
                $small[$resource->value] = self::LEGACY_SMALL_DEPOSIT_LIMIT;
            }
        }

        $deposits = 0;
        $reserved = [];
        foreach ($this->resourceDeposits as $deposit) {
            $value = $deposit->getResourceType()->value;
            if (isset($small[$value])) {
                $reserved[$value] = $small[$value];
            } elseif ($deposit->getResourceType()->getStorageKind() === StorageKind::BULK) {
                $deposits++;
            }
        }

        return $reserved[$type->value]
            ?? min(StorageKind::BULK->getDefaultLimitPercent(), intdiv(100 - array_sum($reserved), max(1, $deposits)));
    }

    /**
     * Größte Reste zuerst, bei Gleichstand in der gegebenen Reihenfolge.
     *
     * @param array<string, int> $shares
     *
     * @return array<string, int>
     */
    private static function scaleToHundred(array $shares, int $sum): array
    {
        $scaled = array_map(static fn (int $share): int => intdiv($share * 100, $sum), $shares);
        $rests = array_map(static fn (int $share): int => $share * 100 % $sum, $shares);
        arsort($rests);
        foreach (array_slice(array_keys($rests), 0, 100 - array_sum($scaled)) as $value) {
            $scaled[$value]++;
        }

        return $scaled;
    }

    private function hasDeposit(ResourceType $type): bool
    {
        foreach ($this->resourceDeposits as $deposit) {
            if ($deposit->getResourceType() === $type) {
                return true;
            }
        }

        return false;
    }

    /**
     * T-257: Bestand, ab dem die Produktion dieses Rohstoffs pausiert, bei Schüttgut jeder Zugang (T-357). Der Anteil wächst mit
     * der Lagerart.
     */
    public function getStorageLimitQuantity(ResourceType $type, ?DateTimeImmutable $now = null): int
    {
        $volume = $this->getStorageVolumeCapacity($type->getStorageKind(), $now) * $this->getStorageLimitPercent($type) / 100;

        return (int) floor($volume / ResourceVolumeConfig::getMultiForResource($type));
    }

    /** T-320: So viel dieses Rohstoffs fasst das leere Lager seiner Art, ohne die Grenze des Spielers. */
    public function getStorageCapacityQuantity(ResourceType $type, ?DateTimeImmutable $now = null): int
    {
        return (int) floor($this->getStorageVolumeCapacity($type->getStorageKind(), $now) / ResourceVolumeConfig::getMultiForResource($type));
    }

    /** T-357: So viel dieses Rohstoffs kommt durch Lieferungen höchstens zusammen: Schüttgut nur bis zu seinem Anteil. */
    public function getDeliverableQuantity(ResourceType $type, ?DateTimeImmutable $now = null): int
    {
        return $type->getStorageKind() === StorageKind::BULK
            ? $this->getStorageLimitQuantity($type, $now)
            : $this->getStorageCapacityQuantity($type, $now);
    }

    /**
     * T-257: Wie viele von `quantity` Einheiten die Produktion noch einlagern darf: begrenzt
     * durch die Lagerart und die Grenze des Rohstoffs. Gutschriften aus Entladen, Recycling
     * und Erstattung begrenzt nur `maxAddableQuantity()`, das ist außer bei Schüttgut mehr.
     */
    public function maxProducibleQuantity(ResourceType $type, int $quantity, ?DateTimeImmutable $now = null): int
    {
        return min($this->maxAddableQuantity($type, $quantity, $now), $this->limitRoom($type, $now));
    }

    /**
     * T-310: Was die Produktion dieses Rohstoffs zuerst aufhält, das volle Lager oder die Grenze.
     */
    public function getProductionPause(ResourceType $type, ?DateTimeImmutable $now = null): ProductionPause
    {
        return $this->physicalRoom($type, $now) <= $this->limitRoom($type, $now)
            ? ProductionPause::STORAGE_FULL
            : ProductionPause::LIMIT_REACHED;
    }

    /**
     * T-068 Live-aggregated Defense-Stats für T-103 Battle-Resolver-Konsum.
     * Nur operational Buildings (wirksame Stufe > 0 + `currentHp > 0` für Defense-Types)
     * tragen bei, im Ausbau mit der alten Stufe.
     */
    public function getDefenseStats(?DateTimeImmutable $now = null): \App\Battle\ValueObject\DefenseStats
    {
        $shieldHp = 0;
        $shieldHpMax = 0;
        $turretDamage = 0;
        $sensorRange = 0;
        $aaDamage = 0;

        foreach ($this->buildings as $b) {
            if (!$b->isOperational($now)) {
                continue;
            }
            $type = $b->getType();
            if (!$type->isDefenseBuilding()) {
                continue;
            }
            $level = $b->getEffectiveLevel($now);
            // Planet-Shield-Buffer (Q2). Foundation: shieldHp = shieldHpMax; T-103
            // managed Battle-Shield-Depletion via eigene Mechanik.
            $shieldContribution = $type->getDefenseShieldHpPerLevel() * $level;
            $shieldHp += $shieldContribution;
            $shieldHpMax += $shieldContribution;
            $turretDamage += $type->getDefenseTurretDamagePerLevel() * $level;
            $sensorRange = max($sensorRange, $type->getSensorRangePerLevel() * $level);
            $aaDamage += $type->getDefenseAaDamagePerLevel() * $level;
        }

        return new \App\Battle\ValueObject\DefenseStats(
            shieldHp: $shieldHp,
            shieldHpMax: $shieldHpMax,
            turretDamage: $turretDamage,
            sensorRange: $sensorRange,
            aaDamage: $aaDamage,
        );
    }

    /**
     * T-065 Power-Net pro Planet. Summe der Produktion aller Gebäude mit ihrer wirksamen Stufe.
     * Foundation-Producer: HUB liefert `50 + 25/Lvl` per Instance. T-071 erweitert
     * dies um dedizierte Power-Plants (Solar/Fusion/Antimatter).
     */
    public function getPowerProduced(?DateTimeImmutable $now = null): int
    {
        $sum = 0;
        foreach ($this->buildings as $b) {
            $level = $b->getEffectiveLevel($now);
            // Stufe 0 überspringen: die Formel des HUB hat einen Sockel.
            if ($level > 0) {
                $sum += $b->getType()->getPowerProduction($level);
            }
        }

        return $sum;
    }

    /**
     * T-065 Power-Net pro Planet. Summe der Consumption aller Gebäude mit ihrer wirksamen Stufe.
     */
    public function getPowerConsumed(?DateTimeImmutable $now = null): int
    {
        $sum = 0;
        foreach ($this->buildings as $b) {
            $sum += $b->getType()->getPowerConsumption($b->getEffectiveLevel($now));
        }

        return $sum;
    }

    public function getPowerBalance(?DateTimeImmutable $now = null): int
    {
        return $this->getPowerProduced($now) - $this->getPowerConsumed($now);
    }

    /**
     * T-065 Throttle-Ratio (Q1=b Hard-Linear). Bei `consumed > produced` drosseln
     * Mines/Refineries/Renewable proportional. Bei `consumed <= produced` voller
     * Output (1.0). `consumed = 0` → 1.0 (kein div-by-zero).
     */
    public function getPowerThrottleRatio(?DateTimeImmutable $now = null): float
    {
        $consumed = $this->getPowerConsumed($now);
        if ($consumed <= 0) {
            return 1.0;
        }
        $produced = $this->getPowerProduced($now);

        return min(1.0, $produced / $consumed);
    }

    /**
     * T-063: PlanetType-Bonus × Size-Faktor → Effective Mining-Multiplier.
     * Formel: max(0, 1 + typeBonus × sizeFactor). Multipliziert Mining-Output.
     *
     * T-070: Stack mit `CULTURAL_CENTER`-Bonus (+2%/Level, capped +20%).
     * T-370: Im Außencluster fördert jede Mine mehr (`ClusterKind`).
     */
    public function getEffectiveMiningMultiplier(ResourceType $resource, ?DateTimeImmutable $now = null): float
    {
        return $this->effectiveBonus($this->type->getMiningBonus($resource))
            * $this->getCulturalCenterMultiplier($now)
            * ($this->solarSystem?->getCluster()->getMiningMultiplier() ?? 1.0);
    }

    /** T-241: Mehr Ertrag der Raffinerien aus demselben Einsatz, wie bei den Minen. */
    public function getEffectiveRefinementMultiplier(ResourceType $resource, ?DateTimeImmutable $now = null): float
    {
        return $this->effectiveBonus($this->type->getRefinementBonus($resource)) * $this->getCulturalCenterMultiplier($now);
    }

    /**
     * T-070: Cultural-Center boostet Mining + Refinement um +2%/Level (capped
     * +20%). Idle-Wert ist 1.0 (kein Cultural-Center oder Level 0).
     *
     * Rechnet mit `getEffectiveLevel($now)` wie die Pop-Cap-Berechnung (T-236).
     */
    public function getCulturalCenterMultiplier(?DateTimeImmutable $now = null): float
    {
        $level = 0;
        foreach ($this->buildings as $building) {
            if ($building->getType() !== \App\Building\ValueObject\BuildingType::CULTURAL_CENTER) {
                continue;
            }
            $level = $building->getEffectiveLevel($now);
            break; // CULTURAL_CENTER ist strikt-unique pro Planet (T-070)
        }
        if ($level <= 0) {
            return 1.0;
        }

        return 1.0 + min(0.20, 0.02 * $level);
    }

    public function getEffectivePopGrowthMultiplier(): float
    {
        return $this->effectiveBonus($this->type->getPopGrowthBonus());
    }

    /**
     * Construction-Speed: Duration wird durch diesen Multiplier dividiert.
     * Mindest-Multiplier 0.1 (vermeidet Div-by-zero und extreme Speedups).
     */
    public function getEffectiveConstructionSpeedMultiplier(\App\Building\ValueObject\BuildingType $building): float
    {
        $bonus = $this->type->getConstructionSpeedBonus($building);
        $sizeFactor = $this->size->getDepositMultiplier();

        return max(0.1, 1.0 + $bonus * $sizeFactor);
    }

    private function effectiveBonus(float $typeBonus): float
    {
        $sizeFactor = $this->size->getDepositMultiplier();

        return max(0.0, 1.0 + $typeBonus * $sizeFactor);
    }
}
