<?php

declare(strict_types=1);

namespace App\Ship\Command;

use App\Common\Interface\CommandHandlerInterface;
use App\Ship\Model\Ship;
use App\Ship\Service\SalvageShuttleService;

class StartShuttleCommandHandler implements CommandHandlerInterface
{
    public function __construct(private SalvageShuttleService $service)
    {
    }

    public function __invoke(StartShuttleCommand $command): Ship
    {
        return $this->service->start($command->playerId, $command->shipId, $command->fieldId, $command->targetId);
    }
}
