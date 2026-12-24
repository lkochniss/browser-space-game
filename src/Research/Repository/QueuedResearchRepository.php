<?php

declare(strict_types=1);

namespace App\Research\Repository;

use App\Player\Model\Player;
use App\Research\Model\QueuedResearch;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<QueuedResearch>
 */
class QueuedResearchRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, QueuedResearch::class);
    }

    /** @return list<QueuedResearch> in Startreihenfolge */
    public function findByPlayer(Player $player): array
    {
        return $this->findBy(['player' => $player], ['position' => 'ASC']);
    }
}
