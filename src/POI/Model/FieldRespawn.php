<?php

declare(strict_types=1);

namespace App\POI\Model;

use App\Common\Doctrine\Type\PoiIdType;
use App\POI\Repository\FieldRespawnRepository;
use App\POI\ValueObject\PoiId;
use App\SolarSystem\Model\SolarSystem;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/**
 * T-406: Ein leer abgebautes Asteroidenfeld, das noch neu entstehen muss. Die Id ist die des alten Felds, je Feld gibt es also
 * höchstens einen Eintrag. Das alte Feld selbst ist gelöscht.
 */
#[ORM\Entity(repositoryClass: FieldRespawnRepository::class)]
#[ORM\Table(name: 'field_respawns')]
class FieldRespawn
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: PoiIdType::NAME)]
        private PoiId $id,

        /** Das System des alten Felds. */
        #[ORM\ManyToOne(targetEntity: SolarSystem::class)]
        #[ORM\JoinColumn(name: 'solar_system_id', referencedColumnName: 'id', nullable: false)]
        private SolarSystem $solarSystem,

        #[ORM\Column(name: 'due_at', type: 'datetime_immutable')]
        private DateTimeImmutable $dueAt,
    ) {
    }

    public function getId(): PoiId
    {
        return $this->id;
    }

    public function getSolarSystem(): SolarSystem
    {
        return $this->solarSystem;
    }

    public function getDueAt(): DateTimeImmutable
    {
        return $this->dueAt;
    }
}
