<?php

declare(strict_types=1);

namespace App\Fleet\Model;

use App\Common\Doctrine\Type\FleetIdType;
use App\Fleet\Repository\FleetRepository;
use App\Fleet\ValueObject\ColonyFlight;
use App\Fleet\ValueObject\Drive;
use App\Fleet\ValueObject\FleetId;
use App\Fleet\ValueObject\FleetStatus;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\Tick\ValueObject\TickLength;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * T-017 Fleet-Container. Persistent (User-Decision):
 * - Player legt Fleet manuell an via CreateFleetCommand
 * - Schiffe sind in genau einer Fleet (Doc-Vorgabe)
 * - Fleet hat Status DOCKED (am originPlanet, T-333: oder am Rand eines Systems) oder IN_TRANSIT (ships.planet=null)
 * - Bei Ankunft (FleetArrivalService): status=DOCKED, originPlanet=targetPlanet,
 *   targetPlanet=null
 *
 * Travel-Time = baseDuration / (min(ship.type.getSpeed) × Antrieb) — langsamstes Schiff
 * bestimmt die Fleet-Speed.
 */
#[ORM\Entity(repositoryClass: FleetRepository::class)]
#[ORM\Table(name: 'fleets')]
class Fleet
{
    /** @var Collection<int, Ship> */
    #[ORM\OneToMany(targetEntity: Ship::class, mappedBy: 'fleet')]
    private Collection $ships;

    /** T-294: NULL für alle Flüge, die keine Kolonie gründen sollen. */
    #[ORM\Column(name: 'colony_flight', type: 'string', length: 16, enumType: ColonyFlight::class, nullable: true)]
    private ?ColonyFlight $colonyFlight = null;

    /**
     * T-295: Verbrauch des letzten Flugs je geflogenem Tick in Promille, festgelegt beim Start: Forschung während
     * des Flugs ändert nichts mehr. T-300, T-333: Er liegt meist weit über 1000, der Flug hat weniger Ticks als Vorrat.
     * NULL bei Flügen von vorher, dann gilt der volle Verbrauch.
     */
    #[ORM\Column(name: 'consumption_permille', type: 'integer', nullable: true)]
    private ?int $consumptionPermille = null;

    /** T-333: Rand des Systems, an dem die Flotte liegt oder von dem sie kommt. `originPlanet` ist dann NULL. */
    #[ORM\ManyToOne(targetEntity: SolarSystem::class)]
    #[ORM\JoinColumn(name: 'origin_rim_id', referencedColumnName: 'id', nullable: true)]
    private ?SolarSystem $originRim = null;

    /** T-333: Rand des Systems, zu dem die Flotte fliegt. `targetPlanet` ist dann NULL. */
    #[ORM\ManyToOne(targetEntity: SolarSystem::class)]
    #[ORM\JoinColumn(name: 'target_rim_id', referencedColumnName: 'id', nullable: true)]
    private ?SolarSystem $targetRim = null;

    /** T-333: Rand eines Systems als Endziel einer Route. `routeDestination` ist dann NULL. */
    #[ORM\ManyToOne(targetEntity: SolarSystem::class)]
    #[ORM\JoinColumn(name: 'route_rim_id', referencedColumnName: 'id', nullable: true)]
    private ?SolarSystem $routeRim = null;

    /**
     * T-307: Endziel eines Flugs mit Zwischenstopps, `targetPlanet` ist dann das Ziel der Etappe. NULL bei direkten Flügen.
     * Gesetzt und DOCKED heißt: die Flotte wartet an einem Zwischenstopp.
     */
    #[ORM\ManyToOne(targetEntity: Planet::class)]
    #[ORM\JoinColumn(name: 'route_destination_id', referencedColumnName: 'id', nullable: true)]
    private ?Planet $routeDestination = null;

    /** Nummer der laufenden oder zuletzt geflogenen Etappe, ab 1. */
    #[ORM\Column(name: 'route_leg', type: 'integer', nullable: true)]
    private ?int $routeLeg = null;

    #[ORM\Column(name: 'route_legs', type: 'integer', nullable: true)]
    private ?int $routeLegs = null;

    #[ORM\Column(name: 'route_full_tank', type: 'boolean', nullable: true)]
    private ?bool $routeFullTank = null;

    /**
     * T-332: IDs der gewählten Stopps, die nach dem Ziel der laufenden Etappe noch kommen. NULL: nichts gewählt, an jedem Stopp
     * zählt die beste Route.
     *
     * @var list<string>|null
     */
    #[ORM\Column(name: 'route_stops', type: 'json', nullable: true)]
    private ?array $routeStops = null;

    /** T-332: Die gewählte Route ging auf dem letzten Flug nicht mehr. Bleibt nach der Ankunft stehen, bis die Flotte neu startet. */
    #[ORM\Column(name: 'route_changed', type: 'boolean', nullable: true)]
    private ?bool $routeChanged = null;

    /**
     * T-358: So viel Wasser, Nahrung und Sauerstoff je Schiff muss am Ziel für den Rückflug noch da sein, in Tank und Fracht zusammen.
     * Gilt bis zum nächsten Start, gesetzt nur von Handelsrouten.
     */
    #[ORM\Column(name: 'return_supplies', type: 'integer', nullable: true)]
    private ?int $returnSupplies = null;

    /** T-358: Seit diesem Tick kommt die Flotte aus Mangel an Vorrat nicht weg. NULL: sie sitzt nicht fest. */
    #[ORM\Column(name: 'stranded_since', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $strandedSince = null;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: FleetIdType::NAME)]
        private FleetId $id,

        #[ORM\ManyToOne(targetEntity: Player::class)]
        #[ORM\JoinColumn(name: 'player_id', referencedColumnName: 'id', nullable: false)]
        private Player $player,

        #[ORM\Column(type: 'string', length: 32, enumType: FleetStatus::class)]
        private FleetStatus $status,

        #[ORM\ManyToOne(targetEntity: Planet::class)]
        #[ORM\JoinColumn(name: 'origin_planet_id', referencedColumnName: 'id', nullable: true)]
        private ?Planet $originPlanet = null,

        #[ORM\ManyToOne(targetEntity: Planet::class)]
        #[ORM\JoinColumn(name: 'target_planet_id', referencedColumnName: 'id', nullable: true)]
        private ?Planet $targetPlanet = null,

        #[ORM\Column(name: 'departed_at', type: 'datetime_immutable', nullable: true)]
        private ?DateTimeImmutable $departedAt = null,

        #[ORM\Column(name: 'arrived_at', type: 'datetime_immutable', nullable: true)]
        private ?DateTimeImmutable $arrivedAt = null,
    ) {
        $this->ships = new ArrayCollection();
    }

    public function getId(): FleetId
    {
        return $this->id;
    }

    public function getPlayer(): Player
    {
        return $this->player;
    }

    public function getStatus(): FleetStatus
    {
        return $this->status;
    }

    public function setStatus(FleetStatus $status): void
    {
        $this->status = $status;
    }

    public function getColonyFlight(): ?ColonyFlight
    {
        return $this->colonyFlight;
    }

    public function setColonyFlight(?ColonyFlight $colonyFlight): void
    {
        $this->colonyFlight = $colonyFlight;
    }

    public function setConsumptionPermille(int $consumptionPermille): void
    {
        $this->consumptionPermille = $consumptionPermille;
    }

    /** @param list<string>|null $stops T-332: gewählte Stopps nach dieser Etappe, NULL: nichts gewählt */
    public function followRoute(Planet|SolarSystem $destination, int $leg, int $legs, bool $fullTank, ?array $stops = null): void
    {
        [$this->routeDestination, $this->routeRim] = self::split($destination);
        $this->routeLeg = $leg;
        $this->routeLegs = $legs;
        $this->routeFullTank = $fullTank;
        $this->routeStops = $stops;
    }

    public function endRoute(): void
    {
        $this->routeDestination = null;
        $this->routeRim = null;
        $this->routeLeg = null;
        $this->routeLegs = null;
        $this->routeFullTank = null;
        $this->routeStops = null;
    }

    /** @return list<string>|null T-332: Planeten-IDs der gewählten Stopps, die noch kommen, NULL: nichts gewählt */
    public function getRouteStops(): ?array
    {
        return $this->routeStops;
    }

    /** T-332 */
    public function isRouteChanged(): bool
    {
        return $this->routeChanged ?? false;
    }

    /** T-332 */
    public function setRouteChanged(bool $changed): void
    {
        $this->routeChanged = $changed;
    }

    /** T-358 */
    public function getReturnSupplies(): int
    {
        return $this->returnSupplies ?? 0;
    }

    /** T-358 */
    public function setReturnSupplies(int $returnSupplies): void
    {
        $this->returnSupplies = $returnSupplies;
    }

    /** T-358 */
    public function getStrandedSince(): ?DateTimeImmutable
    {
        return $this->strandedSince;
    }

    /** T-358 */
    public function setStrandedSince(?DateTimeImmutable $strandedSince): void
    {
        $this->strandedSince = $strandedSince;
    }

    /** T-358: Der laufende oder letzte Flug war ein Notheimflug: nur er verbraucht nichts. */
    public function isEmergencyFlight(): bool
    {
        return $this->consumptionPermille === 0;
    }

    public function getRouteDestination(): Planet|SolarSystem|null
    {
        return $this->routeDestination ?? $this->routeRim;
    }

    public function getRouteLeg(): int
    {
        return $this->routeLeg ?? 1;
    }

    public function getRouteLegs(): int
    {
        return $this->routeLegs ?? 1;
    }

    public function isRouteFullTank(): bool
    {
        return $this->routeFullTank ?? false;
    }

    /** T-307: Wohin die Flotte am Ende will, bei direkten Flügen das Ziel. */
    public function getDestination(): Planet|SolarSystem|null
    {
        return $this->getRouteDestination() ?? $this->getTarget();
    }

    /** T-307: Diese Etappe endet an einem Zwischenstopp. */
    public function isFlyingToStopover(): bool
    {
        return $this->isInTransit() && $this->getRouteDestination() !== null && $this->getRouteDestination() !== $this->getTarget();
    }

    public function isWaitingAtStopover(): bool
    {
        return $this->isDocked() && $this->getRouteDestination() !== null;
    }

    /** T-333: Wo die Flotte liegt oder herkommt. Ein System steht für seinen Rand. */
    public function getOrigin(): Planet|SolarSystem|null
    {
        return $this->originPlanet ?? $this->originRim;
    }

    public function setOrigin(Planet|SolarSystem|null $origin): void
    {
        [$this->originPlanet, $this->originRim] = self::split($origin);
    }

    /** T-333: Wohin die laufende Etappe geht. Ein System steht für seinen Rand. */
    public function getTarget(): Planet|SolarSystem|null
    {
        return $this->targetPlanet ?? $this->targetRim;
    }

    public function setTarget(Planet|SolarSystem|null $target): void
    {
        [$this->targetPlanet, $this->targetRim] = self::split($target);
    }

    /** T-333: Die Schiffe haben dann keinen Planeten, nur ihre Flotte weiß, wo sie sind. */
    public function isAtRim(): bool
    {
        return $this->isDocked() && $this->originRim !== null;
    }

    /** T-335: Nur hier dürfen Schiffe die Flotte verlassen, anderswo ließe sich keine neue bilden. */
    public function isAtOwnPlanet(): bool
    {
        return $this->isDocked() && $this->originPlanet?->isOwnedBy($this->player) === true;
    }

    /** @return array{Planet|null, SolarSystem|null} */
    private static function split(Planet|SolarSystem|null $place): array
    {
        return $place instanceof Planet ? [$place, null] : [null, $place];
    }

    public function getOriginPlanet(): ?Planet
    {
        return $this->originPlanet;
    }

    public function setOriginPlanet(?Planet $planet): void
    {
        $this->setOrigin($planet);
    }

    public function getTargetPlanet(): ?Planet
    {
        return $this->targetPlanet;
    }

    public function setTargetPlanet(?Planet $planet): void
    {
        $this->setTarget($planet);
    }

    public function getDepartedAt(): ?DateTimeImmutable
    {
        return $this->departedAt;
    }

    public function setDepartedAt(?DateTimeImmutable $at): void
    {
        $this->departedAt = $at;
    }

    public function getArrivedAt(): ?DateTimeImmutable
    {
        return $this->arrivedAt;
    }

    public function setArrivedAt(?DateTimeImmutable $at): void
    {
        $this->arrivedAt = $at;
    }

    /**
     * T-295: Was der Flug bis zu dieser Zeit aus jedem Tank verbraucht hat, nach geflogenen Sekunden und aufgerundet: so ist kein
     * Flug gratis, und wer gleich umkehrt, bezahlt nicht einen ganzen Tick (T-333).
     */
    public function getUsedSupplies(DateTimeImmutable $until): int
    {
        if ($this->departedAt === null) {
            return 0;
        }
        $end = min($until->getTimestamp(), $this->arrivedAt?->getTimestamp() ?? PHP_INT_MAX);
        $seconds = max(0, $end - $this->departedAt->getTimestamp());

        return (int) ceil($seconds * ($this->consumptionPermille ?? Drive::FULL_CONSUMPTION) / (TickLength::SECONDS * Drive::FULL_CONSUMPTION));
    }

    /**
     * @return Collection<int, Ship>
     */
    public function getShips(): Collection
    {
        return $this->ships;
    }

    /**
     * Bidirektional: setzt ship.fleet + fügt zur ships-Collection hinzu.
     * Erforderlich, weil Doctrine OneToMany sonst lazy + einseitig befüllt wird —
     * Fleet sieht die frisch zugewiesenen Ships sonst erst nach em->refresh.
     */
    public function attachShip(Ship $ship): void
    {
        if (!$this->ships->contains($ship)) {
            $this->ships->add($ship);
        }
        if ($ship->getFleet() !== $this) {
            $ship->setFleet($this);
        }
    }

    public function detachShip(Ship $ship): void
    {
        if ($this->ships->contains($ship)) {
            $this->ships->removeElement($ship);
        }
        if ($ship->getFleet() === $this) {
            $ship->setFleet(null);
        }
    }

    /** T-328: Das Schiff, das bei einem Kolonieflug gründet, die übrigen begleiten es. NULL, wenn es fehlt. */
    public function getColonyShip(): ?Ship
    {
        foreach ($this->ships as $ship) {
            if ($ship->getType() === ShipType::COLONY_SHIP) {
                return $ship;
            }
        }

        return null;
    }

    public function isDocked(): bool
    {
        return $this->status === FleetStatus::DOCKED;
    }

    /**
     * T-104b Fleet-Commander-Aura: höchster FC-Tier aller Captains in der
     * Flotte. CrewRepository wird vom Battle-Resolver (T-103b) injiziert —
     * Model selber kennt keine Repository, daher braucht Caller den max-
     * Lookup; diese Methode liefert die Captains-Liste, Caller iteriert.
     *
     * Foundation-API: hier nur Stub-Helper, Battle-Wiring kommt mit T-103b.
     */
    public function shipCount(): int
    {
        return $this->ships->count();
    }

    public function isInTransit(): bool
    {
        return $this->status === FleetStatus::IN_TRANSIT;
    }

    /**
     * Langsamstes Schiff bestimmt die Fleet-Speed (T-017 User-Decision).
     * Ohne Antrieb, den rechnet der `FlightPlanner` ein (T-295).
     *
     * Liefert 1.0 als Default für leere Fleets (sollte nie aufgerufen werden).
     */
    public function getMinSpeed(): float
    {
        $minSpeed = null;
        foreach ($this->ships as $ship) {
            $speed = $ship->getType()->getSpeed();
            if ($minSpeed === null || $speed < $minSpeed) {
                $minSpeed = $speed;
            }
        }

        return $minSpeed ?? 1.0;
    }
}
