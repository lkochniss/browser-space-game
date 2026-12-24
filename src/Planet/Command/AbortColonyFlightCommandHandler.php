<?php

declare(strict_types=1);

namespace App\Planet\Command;

use App\Common\Interface\CommandHandlerInterface;
use App\Fleet\Model\Fleet;
use App\Planet\Service\ColonyFlightService;

class AbortColonyFlightCommandHandler implements CommandHandlerInterface
{
    public function __construct(private ColonyFlightService $service)
    {
    }

    public function __invoke(AbortColonyFlightCommand $command): Fleet
    {
        return $this->service->abort($command->playerId, $command->fleetId);
    }
}
