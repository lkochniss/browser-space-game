<?php

declare(strict_types=1);

namespace App\Planet\Command;

use App\Common\Interface\CommandHandlerInterface;
use App\Planet\Model\Planet;
use App\Planet\Service\SetStorageLimitCommandService;

class SetStorageLimitCommandHandler implements CommandHandlerInterface
{
    public function __construct(private SetStorageLimitCommandService $service)
    {
    }

    public function __invoke(SetStorageLimitCommand $command): Planet
    {
        return $this->service->__invoke($command->playerId, $command->planetId, $command->resource, $command->percent);
    }
}
