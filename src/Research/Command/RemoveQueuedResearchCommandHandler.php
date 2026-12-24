<?php

declare(strict_types=1);

namespace App\Research\Command;

use App\Common\Interface\CommandHandlerInterface;
use App\Research\Service\ResearchQueueService;

class RemoveQueuedResearchCommandHandler implements CommandHandlerInterface
{
    public function __construct(private ResearchQueueService $queue)
    {
    }

    public function __invoke(RemoveQueuedResearchCommand $command): null
    {
        $this->queue->remove($command->playerId, $command->entryId);

        return null;
    }
}
