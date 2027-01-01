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

    /** Kein Kampf darf mehr auf eine gelöschte Flotte zeigen. Ruft `ForgetRemovedFleet` bei jedem Löschen auf, der Löschende speichert. */
    public function forgetFleet(Fleet $fleet): void
    {
        foreach ([...$this->findBy(['attackerFleet' => $fleet]), ...$this->findBy(['defenderFleet' => $fleet])] as $battle) {
            $battle->forgetFleet($fleet);
        }
    }
}
