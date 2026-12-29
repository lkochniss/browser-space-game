<?php

declare(strict_types=1);

namespace App\Fleet\Repository;

use App\Fleet\Model\Fleet;
use App\Fleet\ValueObject\ColonyFlight;
use App\Fleet\ValueObject\FleetStatus;
use App\Player\Model\Player;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Fleet>
 */
class FleetRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Fleet::class);
    }

    /**
     * Findet alle Fleets die bis $now angekommen sind (status=IN_TRANSIT, arrivedAt<=now).
     *
     * @return list<Fleet>
     */
    public function findArrivedFleets(DateTimeImmutable $now): array
    {
        return $this->createQueryBuilder('f')
            ->where('f.status = :status')
            ->andWhere('f.arrivedAt <= :now')
            ->setParameter('status', FleetStatus::IN_TRANSIT->value)
            ->setParameter('now', $now)
            // T-294: wer zuerst ankommt, bekommt den Planeten
            ->orderBy('f.arrivedAt', 'ASC')
            ->addOrderBy('f.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * T-307: Flotten des Spielers, die an einem Zwischenstopp liegen.
     *
     * @return list<Fleet>
     */
    public function findWaitingFleets(Player $player): array
    {
        return $this->createQueryBuilder('f')
            ->where('f.status = :status')
            ->andWhere('f.player = :player')
            ->andWhere('f.routeDestination IS NOT NULL OR f.routeRim IS NOT NULL')
            ->setParameter('status', FleetStatus::DOCKED->value)
            ->setParameter('player', $player)
            ->orderBy('f.departedAt', 'ASC')
            ->addOrderBy('f.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /** @return list<Fleet> T-358: alle liegenden Flotten des Spielers mit ihren Schiffen */
    public function findDockedFleets(Player $player): array
    {
        return $this->createQueryBuilder('f')
            ->leftJoin('f.ships', 's')->addSelect('s')
            ->where('f.status = :status')
            ->andWhere('f.player = :player')
            ->setParameter('status', FleetStatus::DOCKED->value)
            ->setParameter('player', $player)
            ->orderBy('f.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * T-294: Kolonieschiffe des Spielers auf dem Hinweg, T-307: auch wartende an einem Zwischenstopp.
     *
     * @return list<Fleet>
     */
    public function findOutboundColonyFlights(Player $player): array
    {
        return $this->findBy([
            'player' => $player,
            'colonyFlight' => ColonyFlight::OUTBOUND,
        ]);
    }
}
