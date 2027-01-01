<?php

declare(strict_types=1);

namespace App\Ship\Command;

use App\Common\Interface\CommandHandlerInterface;
use App\Ship\Model\Ship;
use App\Ship\Service\RepairShipCommandService;

class RepairShipCommandHandler implements CommandHandlerInterface
{
    public function __construct(private RepairShipCommandService $service)
    {
    }

    public function __invoke(RepairShipCommand $command): Ship
    {
        return $this->service->__invoke($command->shipId);
    }
}
