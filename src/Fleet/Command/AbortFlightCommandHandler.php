<?php

declare(strict_types=1);

namespace App\Fleet\Command;

use App\Common\Interface\CommandHandlerInterface;
use App\Fleet\Model\Fleet;
use App\Fleet\Service\FleetRouteService;
use App\Ship\Service\SalvageShuttleService;

class AbortFlightCommandHandler implements CommandHandlerInterface
{
    public function __construct(private FleetRouteService $service, private SalvageShuttleService $shuttles)
    {
    }

    public function __invoke(AbortFlightCommand $command): Fleet
    {
        $fleet = $this->service->abort($command->playerId, $command->fleetId);
        $this->shuttles->takeOver($fleet->getShips());

        return $fleet;
    }
}
