<?php

declare(strict_types=1);

namespace App\Building\Command;

use App\Building\Model\Building;
use App\Building\Model\BuildOrder;
use App\Building\Service\DemolishBuildingCommandService;
use App\Common\Interface\CommandHandlerInterface;

class DemolishBuildingCommandHandler implements CommandHandlerInterface
{
    public function __construct(private DemolishBuildingCommandService $service)
    {
    }

    public function __invoke(DemolishBuildingCommand $command): Building|BuildOrder
    {
        return $this->service->__invoke($command->planetId, $command->buildingId);
    }
}
