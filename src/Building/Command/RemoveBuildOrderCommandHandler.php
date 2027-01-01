<?php

declare(strict_types=1);

namespace App\Building\Command;

use App\Building\Service\BuildQueueService;
use App\Building\Service\BuildQueueStarter;
use App\Common\Interface\ClockInterface;
use App\Common\Interface\CommandHandlerInterface;

class RemoveBuildOrderCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private BuildQueueService $queue,
        private BuildQueueStarter $starter,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(RemoveBuildOrderCommand $command): null
    {
        $planet = $this->queue->remove($command->planetId, $command->orderId);
        // Er kann die anderen aufgehalten haben.
        $this->starter->startWaiting($planet, $this->clock->now());

        return null;
    }
}
