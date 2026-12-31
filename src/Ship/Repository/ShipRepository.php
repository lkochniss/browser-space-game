<?php

declare(strict_types=1);

namespace App\Ship\Repository;

use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\Ship\Model\Ship;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Ship>
 */
class ShipRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Ship::class);
    }

    /**
     * Das älteste zuerst: reicht der Vorrat nicht für alle, wird es zuerst versorgt.
     *
     * @return list<Ship>
     */
    public function findByPlanet(Planet $planet): array
    {
        return $this->findBy(['planet' => $planet], ['finishedAt' => 'ASC', 'id' => 'ASC']);
    }

    /** @return list<Ship> T-361: mit Passagieren an Bord, egal wo und wem */
    public function findWithPassengers(): array
    {
        return $this->createQueryBuilder('s')
            ->where('s.cargo.popCount > 0')
            ->orderBy('s.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * T-315: Alle Schiffe eines Spielers, wo immer sie sind. Besitz wie `Ship::getOwner()`. Schiffe ohne Heimatplanet
     * (alte Spielstände) zählen zum Planeten, an dem sie liegen.
     *
     * @return list<Ship>
     */
    public function findOwnedBy(Player $player): array
    {
        return $this->createQueryBuilder('s')
            ->leftJoin('s.fleet', 'f')
            ->leftJoin('s.homePlanet', 'h')
            ->leftJoin('s.planet', 'p')
            ->where('f.player = :player')
            ->orWhere('f.id IS NULL AND h.player = :player')
            ->orWhere('f.id IS NULL AND h.id IS NULL AND p.player = :player')
            ->setParameter('player', $player)
            ->orderBy('s.finishedAt', 'ASC')
            ->addOrderBy('s.id', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
