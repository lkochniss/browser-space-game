<?php

declare(strict_types=1);

namespace App\Fleet\Command;

use App\Common\Interface\CommandHandlerInterface;
use App\Fleet\Model\Fleet;
use App\Fleet\Service\FleetRouteService;

class AbortFlightCommandHandler implements CommandHandlerInterface
{
    public function __construct(private FleetRouteService $service)
    {
    }

    public function __invoke(AbortFlightCommand $command): Fleet
    {
        return $this->service->abort($command->playerId, $command->fleetId);
    }
}
