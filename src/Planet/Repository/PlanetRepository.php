<?php

declare(strict_types=1);

namespace App\Planet\Repository;

use App\Planet\Model\Planet;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Planet>
 */
class PlanetRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Planet::class);
    }

    /** @return list<Planet> T-361 */
    public function findRuins(): array
    {
        return $this->createQueryBuilder('p')
            ->where('p.ruinedAt IS NOT NULL')
            ->orderBy('p.id', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
