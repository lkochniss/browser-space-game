<?php

declare(strict_types=1);

namespace App\Research\Command;

use App\Common\Interface\CommandHandlerInterface;
use App\Research\Model\ActiveResearch;
use App\Research\Service\ResearchQueueService;

class QueueResearchCommandHandler implements CommandHandlerInterface
{
    public function __construct(private ResearchQueueService $queue)
    {
    }

    public function __invoke(QueueResearchCommand $command): ?ActiveResearch
    {
        return $this->queue->enqueue(
            $command->playerId,
            $command->nodeSlug,
            $command->primaryLabPlanetId,
            $command->boosterLabPlanetIds,
        );
    }
}
