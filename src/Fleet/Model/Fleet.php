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
use App\Tick\ValueObject\TickLength;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * T-017 Fleet-Container. Persistent (User-Decision):
 * - Player legt Fleet manuell an via CreateFleetCommand
 * - Schiffe sind in genau einer Fleet (Doc-Vorgabe)
 * - Fleet hat Status DOCKED (am originPlanet) oder IN_TRANSIT (ships.planet=null)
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
     * des Flugs ändert nichts mehr. T-300: Mit Effizienz kann er über 1000 liegen, der Flug hat dann weniger Ticks.
     * NULL bei Flügen von vorher, dann gilt der volle Verbrauch.
     */
    #[ORM\Column(name: 'consumption_permille', type: 'integer', nullable: true)]
    private ?int $consumptionPermille = null;

    /** T-295: Ab hier zählt die Sprungweite. NULL, bis die Flotte von einem eigenen Planeten startet. */
    #[ORM\ManyToOne(targetEntity: Planet::class)]
    #[ORM\JoinColumn(name: 'last_own_planet_id', referencedColumnName: 'id', nullable: true)]
    private ?Planet $lastOwnPlanet = null;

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

    public function getLastOwnPlanet(): ?Planet
    {
        return $this->lastOwnPlanet;
    }

    public function setLastOwnPlanet(Planet $planet): void
    {
        $this->lastOwnPlanet = $planet;
    }

    public function getOriginPlanet(): ?Planet
    {
        return $this->originPlanet;
    }

    public function setOriginPlanet(?Planet $planet): void
    {
        $this->originPlanet = $planet;
    }

    public function getTargetPlanet(): ?Planet
    {
        return $this->targetPlanet;
    }

    public function setTargetPlanet(?Planet $planet): void
    {
        $this->targetPlanet = $planet;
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
     * T-287: Ticks, die der Flug bis zu dieser Zeit gedauert hat. Angebrochene zählen voll, sonst wären
     * kurze Flüge zwischen zwei Ticks gratis.
     */
    public function getFlownTicks(DateTimeImmutable $until): int
    {
        if ($this->departedAt === null) {
            return 0;
        }
        $end = $until->getTimestamp();
        if ($this->arrivedAt !== null) {
            $end = min($end, $this->arrivedAt->getTimestamp());
        }

        return TickLength::ticksFor($end - $this->departedAt->getTimestamp());
    }

    /** T-295: Was der Flug bis zu dieser Zeit aus jedem Tank verbraucht hat. */
    public function getUsedSupplies(DateTimeImmutable $until): int
    {
        return Drive::suppliesFor($this->getFlownTicks($until), $this->consumptionPermille ?? Drive::FULL_CONSUMPTION);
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
