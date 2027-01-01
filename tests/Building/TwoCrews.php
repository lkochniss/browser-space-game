<?php

declare(strict_types=1);

namespace App\Tests\Building;

use App\Building\Service\BuildQueueCapCalculator;
use App\Player\Model\Player;
use App\Research\Model\PlayerResearch;
use Doctrine\ORM\EntityManagerInterface;

/** T-365: Only the last research lets two construction jobs run at the same time. */
final class TwoCrews
{
    public static function give(EntityManagerInterface $em, Player $player): void
    {
        $em->persist(PlayerResearch::generate($player, BuildQueueCapCalculator::WAITING_RESEARCH, 3));
        $em->persist(PlayerResearch::generate($player, BuildQueueCapCalculator::PARALLEL_RESEARCH, 1));
        $em->flush();
    }
}
