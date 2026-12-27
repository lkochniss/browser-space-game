<?php

declare(strict_types=1);

namespace App\Trade\Repository;

use App\Player\Model\Player;
use App\Ship\Model\Ship;
use App\Trade\Model\TradeRoute;
use App\Trade\ValueObject\TradeRouteStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TradeRoute>
 */
class TradeRouteRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TradeRoute::class);
    }

    /** @return list<TradeRoute> T-290: in fester Reihenfolge, Routen können sich Bestand und Lagerplatz teilen */
    public function findActive(): array
    {
        return $this->createQueryBuilder('r')
            // T-341: Schiff, Flotte und deren Schiffe gleich mit, sonst kostet jede Route in jedem Tick drei weitere Abfragen.
            ->leftJoin('r.boundShip', 's')->addSelect('s')
            ->leftJoin('s.fleet', 'f')->addSelect('f')
            ->leftJoin('f.ships', 'fs')->addSelect('fs')
            ->where('r.status IN (:running)')
            ->setParameter('running', [TradeRouteStatus::ACTIVE->value, TradeRouteStatus::SINGLE_TRIP->value])
            ->orderBy('r.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /** @return list<TradeRoute> T-341: ohne beendete */
    public function findOpenByPlayer(Player $player): array
    {
        return $this->createQueryBuilder('r')
            ->where('r.owner = :player')
            ->andWhere('r.status != :cancelled')
            ->setParameter('player', $player)
            ->setParameter('cancelled', TradeRouteStatus::CANCELLED->value)
            ->orderBy('r.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * T-341: Ein Schiff, das verschwindet, nimmt seine Routen mit: die Zeilen zeigen auf das Schiff, MySQL lehnte das Löschen sonst ab.
     * Speichert nicht selbst.
     */
    public function removeOf(Ship $ship): void
    {
        foreach ($this->findBy(['boundShip' => $ship]) as $route) {
            $this->getEntityManager()->remove($route);
        }
    }

    public function findByShip(Ship $ship): ?TradeRoute
    {
        return $this->createQueryBuilder('r')
            ->where('r.boundShip = :s')
            ->andWhere('r.status != :cancelled')
            ->setParameter('s', $ship)
            ->setParameter('cancelled', TradeRouteStatus::CANCELLED->value)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
