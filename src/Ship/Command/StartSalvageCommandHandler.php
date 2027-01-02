<?php

declare(strict_types=1);

namespace App\Ship\Command;

use App\Common\Interface\CommandHandlerInterface;
use App\Ship\Model\Ship;
use App\Ship\Service\SalvageShuttleService;
use App\Ship\Service\StartSalvageCommandService;

class StartSalvageCommandHandler implements CommandHandlerInterface
{
    public function __construct(private StartSalvageCommandService $service, private SalvageShuttleService $shuttles)
    {
    }

    public function __invoke(StartSalvageCommand $command): Ship
    {
        $ship = $this->service->__invoke($command->shipId, $command->poiId, $command->resourceType, $command->limit);
        $this->shuttles->takeOver([$ship]);

        return $ship;
    }
}
