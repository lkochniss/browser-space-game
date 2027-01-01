<?php

declare(strict_types=1);

namespace App\Building\Model;

use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Building\ValueObject\BuildJob;
use App\Common\Doctrine\Type\BuildingIdType;
use App\Planet\Model\Planet;
use App\Resource\ValueObject\StorageKind;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/**
 * T-365: Wartender Auftrag in der Bauschlange eines Planeten. Die Rohstoffe sind schon bezahlt, Einwohner und Bauzeit
 * stehen erst beim Start fest.
 */
#[ORM\Entity]
#[ORM\Table(name: 'build_queue')]
class BuildOrder
{
    /** @param array<string, int> $paid ResourceType-Wert => bezahlte Menge */
    public function __construct(
        /** Ein Neubau behält diese ID als Gebäude: so ergibt ein langer Zeitsprung dieselben IDs wie viele kurze. */
        #[ORM\Id]
        #[ORM\Column(type: BuildingIdType::NAME)]
        private BuildingId $id,

        #[ORM\ManyToOne(targetEntity: Planet::class, inversedBy: 'buildOrders')]
        #[ORM\JoinColumn(name: 'planet_id', referencedColumnName: 'id', nullable: false)]
        private Planet $planet,

        #[ORM\Column(name: 'job', type: 'string', length: 16, enumType: BuildJob::class)]
        private BuildJob $job,

        #[ORM\Column(name: 'building_type', type: 'string', length: 32, enumType: BuildingType::class)]
        private BuildingType $type,

        /** Reihenfolge, die kleinste startet zuerst. Lücken sind erlaubt. */
        #[ORM\Column(name: 'position', type: 'integer')]
        private int $position,

        #[ORM\Column(name: 'queued_at', type: 'datetime_immutable')]
        private DateTimeImmutable $queuedAt,

        #[ORM\Column(name: 'paid', type: 'json')]
        private array $paid = [],

        /** Das Gebäude, das ausgebaut oder abgerissen wird. NULL beim Neubau. */
        #[ORM\Column(name: 'building_id', type: BuildingIdType::NAME, nullable: true)]
        private ?BuildingId $buildingId = null,

        /** Nur beim Depot: die Lagerart der neuen Stufe. */
        #[ORM\Column(name: 'storage_kind', type: 'string', length: 16, nullable: true, enumType: StorageKind::class)]
        private ?StorageKind $storageKind = null,
    ) {
    }

    /** Der Start ist an fehlenden Einwohnern gescheitert. Dann versucht es nur noch der Welt-Tick erneut. */
    #[ORM\Column(name: 'blocked', type: 'boolean', options: ['default' => false])]
    private bool $blocked = false;

    public function isBlocked(): bool
    {
        return $this->blocked;
    }

    public function markBlocked(): void
    {
        $this->blocked = true;
    }

    public function getId(): BuildingId
    {
        return $this->id;
    }

    public function getPlanet(): Planet
    {
        return $this->planet;
    }

    public function getJob(): BuildJob
    {
        return $this->job;
    }

    public function getType(): BuildingType
    {
        return $this->type;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function getQueuedAt(): DateTimeImmutable
    {
        return $this->queuedAt;
    }

    /** @return array<string, int> */
    public function getPaid(): array
    {
        return $this->paid;
    }

    public function getStorageKind(): ?StorageKind
    {
        return $this->storageKind;
    }

    public function isFor(BuildJob $job, Building $building): bool
    {
        return $this->job === $job && $this->buildingId?->equals($building->getId()) === true;
    }

    /** Das bestehende Gebäude dieses Auftrags, NULL beim Neubau. */
    public function findBuilding(): ?Building
    {
        foreach ($this->buildingId === null ? [] : $this->planet->getBuildings() as $building) {
            if ($building->getId()->equals($this->buildingId)) {
                return $building;
            }
        }

        return null;
    }
}
