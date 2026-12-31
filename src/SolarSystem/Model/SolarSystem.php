<?php

declare(strict_types=1);

namespace App\SolarSystem\Model;

use App\Common\Doctrine\Type\SolarSystemIdType;
use App\POI\Model\Poi;
use App\Planet\Model\Planet;
use App\SolarSystem\Repository\SolarSystemRepository;
use App\SolarSystem\ValueObject\ClusterKind;
use App\SolarSystem\ValueObject\SolarSystemId;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: SolarSystemRepository::class)]
#[ORM\Table(name: 'solar_systems')]
class SolarSystem
{
    /** @var Collection<int, Planet> */
    #[ORM\OneToMany(
        targetEntity: Planet::class,
        mappedBy: 'solarSystem',
        cascade: ['persist'],
    )]
    private Collection $planets;

    /** @var Collection<int, Poi> */
    #[ORM\OneToMany(
        targetEntity: Poi::class,
        mappedBy: 'solarSystem',
        cascade: ['persist'],
    )]
    private Collection $pois;

    /** T-293: Platz auf der Karte. NULL nur in Spielständen von vorher, sie bekommen ihn beim Laden. */
    #[ORM\Column(name: 'position_x', type: 'integer', nullable: true)]
    private ?int $positionX = null;

    #[ORM\Column(name: 'position_y', type: 'integer', nullable: true)]
    private ?int $positionY = null;

    /** T-370: Das System mit dem Sternentor, hinter dem dieses liegt. NULL im Startcluster. */
    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(name: 'gate_system_id', referencedColumnName: 'id', nullable: true)]
    private ?SolarSystem $gateSystem = null;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: SolarSystemIdType::NAME)]
        private SolarSystemId $id,

        #[ORM\Column(type: 'string', length: 64)]
        private string $name,
    ) {
        $this->planets = new ArrayCollection();
        $this->pois = new ArrayCollection();
    }

    /**
     * Generates a system with auto-derived name like "Sol-7A3F" from the first 4 hex chars of the UUID.
     */
    public static function generate(SolarSystemId $id): self
    {
        $shortHash = strtoupper(substr(str_replace('-', '', (string) $id), 0, 4));

        return new self($id, sprintf('Sol-%s', $shortHash));
    }

    public function getId(): SolarSystemId
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getPositionX(): ?int
    {
        return $this->positionX;
    }

    public function getPositionY(): ?int
    {
        return $this->positionY;
    }

    public function placeAt(int $x, int $y): void
    {
        $this->positionX = $x;
        $this->positionY = $y;
    }

    public function getCluster(): ClusterKind
    {
        return $this->gateSystem === null ? ClusterKind::START : ClusterKind::OUTER;
    }

    public function getGateSystem(): ?self
    {
        return $this->gateSystem;
    }

    /** T-370: Macht das System zu einem im Außencluster dieses Sternentors. */
    public function moveBehindGate(self $gate): void
    {
        $this->gateSystem = $gate;
    }

    /**
     * T-293: Entfernung in Schritten, schräg zählt wie gerade. Mindestens 1 zwischen zwei Systemen,
     * auch wenn eines keine Position hat; 0 nur zu sich selbst.
     *
     * T-370: In einen Außencluster und hinaus geht es nur durch sein Tor, das ist von jedem seiner Systeme 1 Schritt weit weg.
     */
    public function stepsTo(self $other): int
    {
        if ($this->id->equals($other->id)) {
            return 0;
        }
        $otherGate = $other->getGateSystem();
        if ((string) $this->gateSystem?->getId() !== (string) $otherGate?->getId()) {
            return ($this->gateSystem === null ? 0 : 1) + ($otherGate === null ? 0 : 1)
                + ($this->gateSystem ?? $this)->stepsTo($otherGate ?? $other);
        }
        if ($this->positionX === null || $this->positionY === null || $other->positionX === null || $other->positionY === null) {
            return 1;
        }

        return max(1, abs($this->positionX - $other->positionX), abs($this->positionY - $other->positionY));
    }

    /** @return Collection<int, Planet> */
    public function getPlanets(): Collection
    {
        return $this->planets;
    }

    public function addPlanet(Planet $planet): void
    {
        if (!$this->planets->contains($planet)) {
            $this->planets->add($planet);
            $planet->setSolarSystem($this);
        }
    }

    /** @return Collection<int, Poi> */
    public function getPois(): Collection
    {
        return $this->pois;
    }

    public function addPoi(Poi $poi): void
    {
        if (!$this->pois->contains($poi)) {
            $this->pois->add($poi);
        }
    }
}
