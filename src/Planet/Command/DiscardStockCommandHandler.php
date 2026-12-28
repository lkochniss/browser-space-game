<?php

declare(strict_types=1);

namespace App\Planet\Command;

use App\Common\Interface\CommandHandlerInterface;
use App\Planet\Model\Planet;
use App\Planet\Service\DiscardStockCommandService;

class DiscardStockCommandHandler implements CommandHandlerInterface
{
    public function __construct(private DiscardStockCommandService $service)
    {
    }

    public function __invoke(DiscardStockCommand $command): Planet
    {
        return $this->service->__invoke($command->playerId, $command->planetId, $command->resource, $command->amount);
    }
}
