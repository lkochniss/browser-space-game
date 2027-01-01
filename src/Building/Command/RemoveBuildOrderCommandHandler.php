<?php

declare(strict_types=1);

namespace App\Building\Command;

use App\Building\Service\BuildQueueService;
use App\Common\Interface\CommandHandlerInterface;

class RemoveBuildOrderCommandHandler implements CommandHandlerInterface
{
    public function __construct(private BuildQueueService $queue)
    {
    }

    public function __invoke(RemoveBuildOrderCommand $command): null
    {
        $this->queue->remove($command->planetId, $command->orderId);

        return null;
    }
}
