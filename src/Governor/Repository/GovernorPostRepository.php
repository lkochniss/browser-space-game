<?php

declare(strict_types=1);

namespace App\Governor\Repository;

use App\Crew\Model\Crew;
use App\Governor\Model\GovernorPost;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<GovernorPost>
 */
class GovernorPostRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, GovernorPost::class);
    }

    /** @return list<GovernorPost> in fester Reihenfolge, nur auf Planeten, die dem Spieler noch gehören */
    public function findByPlayer(Player $player): array
    {
        return $this->createQueryBuilder('g')
            ->join('g.governor', 'c')->addSelect('c')
            ->join('g.planet', 'p')
            ->where('c.owner = :player')
            ->andWhere('p.player = :player')
            ->setParameter('player', $player)
            ->orderBy('g.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findByPlanet(Planet $planet): ?GovernorPost
    {
        return $this->findOneBy(['planet' => $planet]);
    }

    public function findByGovernor(Crew $governor): ?GovernorPost
    {
        return $this->findOneBy(['governor' => $governor]);
    }
}
