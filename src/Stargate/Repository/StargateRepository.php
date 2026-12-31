<?php

declare(strict_types=1);

namespace App\Stargate\Repository;

use App\Player\Model\Player;
use App\Stargate\Model\Stargate;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Stargate>
 */
class StargateRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Stargate::class);
    }

    /** NULL, solange der Spieler keine Stufe begonnen hat. */
    public function findByPlayer(Player $player): ?Stargate
    {
        return $this->findOneBy(['player' => $player]);
    }
}
