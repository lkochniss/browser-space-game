<?php

declare(strict_types=1);

namespace App\POI\Repository;

use App\POI\Model\FieldRespawn;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<FieldRespawn>
 */
class FieldRespawnRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FieldRespawn::class);
    }

    /** @return list<FieldRespawn> in fester Reihenfolge, damit gleiche Würfe gleiche Felder ergeben */
    public function findDue(DateTimeImmutable $at): array
    {
        return $this->createQueryBuilder('r')
            ->where('r.dueAt <= :at')
            ->setParameter('at', $at, Types::DATETIME_IMMUTABLE)
            ->orderBy('r.dueAt', 'ASC')
            ->addOrderBy('r.id', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
