<?php

declare(strict_types=1);

namespace App\Ship\Command;

use App\Common\Interface\CommandHandlerInterface;
use App\Ship\Model\Ship;
use App\Ship\Service\SalvageShuttleService;

class StopShuttleCommandHandler implements CommandHandlerInterface
{
    public function __construct(private SalvageShuttleService $service)
    {
    }

    public function __invoke(StopShuttleCommand $command): Ship
    {
        return $this->service->stop($command->playerId, $command->shipId);
    }
}
