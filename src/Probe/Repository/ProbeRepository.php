<?php

declare(strict_types=1);

namespace App\Probe\Repository;

use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\Probe\Model\Probe;
use App\SolarSystem\Model\SolarSystem;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Probe>
 */
class ProbeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Probe::class);
    }

    /**
     * @return list<Probe>
     */
    public function findByPlanet(Planet $planet): array
    {
        return $this->findBy(['planet' => $planet]);
    }

    /**
     * T-363: Sonden auf eigenen Planeten und die, die der Spieler losgeschickt hat.
     *
     * @return list<Probe>
     */
    public function findOwnedBy(Player $player): array
    {
        /** @var list<Probe> */
        return $this->createQueryBuilder('s')
            ->leftJoin('s.planet', 'p')
            ->andWhere('s.launchedBy = :player OR (s.launchedBy IS NULL AND p.player = :player)')
            ->setParameter('player', $player)
            ->orderBy('s.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findUnderwayTo(Player $player, SolarSystem $system): ?Probe
    {
        return $this->findOneBy(['launchedBy' => $player, 'targetSystem' => $system]);
    }

    /** @return list<Probe> die früheste Ankunft zuerst */
    public function findArrived(DateTimeImmutable $now): array
    {
        /** @var list<Probe> */
        return $this->createQueryBuilder('s')
            ->andWhere('s.arrivesAt <= :now')
            ->setParameter('now', $now, 'datetime_immutable')
            ->orderBy('s.arrivesAt', 'ASC')
            ->addOrderBy('s.id', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
