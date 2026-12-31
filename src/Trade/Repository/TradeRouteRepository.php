<?php

declare(strict_types=1);

namespace App\Trade\Repository;

use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Trade\Model\TradeRoute;
use App\Trade\ValueObject\TradeRouteStatus;
use DateTimeImmutable;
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

    /** @return list<TradeRoute> T-361: offene Routen von oder zu diesem Planeten */
    public function findOpenTouching(Planet $planet): array
    {
        return $this->createQueryBuilder('r')
            ->where('r.sourcePlanet = :planet OR r.targetPlanet = :planet')
            ->andWhere('r.status != :cancelled')
            ->setParameter('planet', $planet)
            ->setParameter('cancelled', TradeRouteStatus::CANCELLED->value)
            ->orderBy('r.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * T-349: Offene Routen mit Tagesmenge ab diesem Planeten.
     *
     * @return list<TradeRoute>
     */
    public function findOpenDailyFrom(Planet $source): array
    {
        return array_values(array_filter(
            $this->findBy(['sourcePlanet' => $source], ['id' => 'ASC']),
            static fn (TradeRoute $route): bool => $route->isDaily() && $route->getStatus() !== TradeRouteStatus::CANCELLED,
        ));
    }

    /** T-349: Die beendete Route mit Tagesmenge für dieselbe Ware zum selben Ziel, die heute am meisten gebracht hat. */
    public function findEndedDaily(Planet $source, Planet $target, ResourceType $resource, DateTimeImmutable $now): ?TradeRoute
    {
        $most = null;
        foreach ($this->findBy(['sourcePlanet' => $source, 'targetPlanet' => $target, 'status' => TradeRouteStatus::CANCELLED], ['id' => 'ASC']) as $route) {
            if ($route->isDaily() && $route->getOutboundGoods()[0]->resource === $resource
                && ($most === null || $route->getLandedToday($now) > $most->getLandedToday($now))) {
                $most = $route;
            }
        }

        return $most;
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
