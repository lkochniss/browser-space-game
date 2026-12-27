<?php

declare(strict_types=1);

namespace App\Governor\Command;

use App\Common\Interface\CommandHandlerInterface;
use App\Governor\Model\GovernorPost;
use App\Governor\Service\GovernorTaskService;

class SetGovernorTaskCommandHandler implements CommandHandlerInterface
{
    public function __construct(private GovernorTaskService $tasks)
    {
    }

    public function __invoke(SetGovernorTaskCommand $command): GovernorPost
    {
        return $this->tasks->set($command->playerId, $command->governorId, $command->targetId, $command->resource, $command->perDay);
    }
}
