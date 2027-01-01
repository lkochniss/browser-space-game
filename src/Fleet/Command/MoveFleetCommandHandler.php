<?php

declare(strict_types=1);

namespace App\Fleet\Command;

use App\Common\Interface\CommandHandlerInterface;
use App\Fleet\Model\Fleet;
use App\Fleet\Service\MoveFleetCommandService;
use App\Ship\Service\SalvageShuttleService;

class MoveFleetCommandHandler implements CommandHandlerInterface
{
    public function __construct(private MoveFleetCommandService $service, private SalvageShuttleService $shuttles)
    {
    }

    public function __invoke(MoveFleetCommand $command): Fleet
    {
        $fleet = $this->service->__invoke($command->fleetId, $command->targetId, $command->fullTank, $command->stops);
        $this->shuttles->takeOver($fleet->getShips());

        return $fleet;
    }
}
