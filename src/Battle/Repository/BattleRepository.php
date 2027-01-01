<?php

declare(strict_types=1);

namespace App\Battle\Repository;

use App\Battle\Model\Battle;
use App\Fleet\Model\Fleet;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Battle>
 */
class BattleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Battle::class);
    }

    /** Vor dem Löschen einer Flotte: kein Kampf darf mehr auf sie zeigen. Der Aufrufer speichert. */
    public function forgetFleet(Fleet $fleet): void
    {
        foreach ([...$this->findBy(['attackerFleet' => $fleet]), ...$this->findBy(['defenderFleet' => $fleet])] as $battle) {
            $battle->forgetFleet($fleet);
        }
    }
}
