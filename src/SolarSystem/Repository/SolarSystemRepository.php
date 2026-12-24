<?php

declare(strict_types=1);

namespace App\SolarSystem\Repository;

use App\SolarSystem\Model\SolarSystem;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SolarSystem>
 */
class SolarSystemRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SolarSystem::class);
    }

    /** T-293: Das System mit der größten x-Position, NULL ohne Systeme mit Position. */
    public function findRightmost(): ?SolarSystem
    {
        return $this->createQueryBuilder('s')
            ->where('s.positionX IS NOT NULL')
            ->orderBy('s.positionX', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** Die Abfrage nach dem Rand der Karte sieht nur Gespeichertes. */
    public function flush(): void
    {
        $this->getEntityManager()->flush();
    }
}
