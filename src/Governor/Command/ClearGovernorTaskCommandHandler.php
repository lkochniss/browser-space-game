<?php

declare(strict_types=1);

namespace App\Governor\Command;

use App\Common\Interface\CommandHandlerInterface;
use App\Governor\Model\GovernorPost;
use App\Governor\Service\GovernorTaskService;

class ClearGovernorTaskCommandHandler implements CommandHandlerInterface
{
    public function __construct(private GovernorTaskService $tasks)
    {
    }

    public function __invoke(ClearGovernorTaskCommand $command): GovernorPost
    {
        return $this->tasks->clear($command->playerId, $command->governorId);
    }
}
