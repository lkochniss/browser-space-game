<?php

declare(strict_types=1);

namespace App\Ship\Command;

use App\Common\Interface\CommandHandlerInterface;
use App\Ship\Model\Ship;
use App\Ship\Service\JettisonCargoCommandService;

class JettisonCargoCommandHandler implements CommandHandlerInterface
{
    public function __construct(private JettisonCargoCommandService $service)
    {
    }

    public function __invoke(JettisonCargoCommand $command): Ship
    {
        return $this->service->__invoke($command->playerId, $command->shipId, $command->resource, $command->amount);
    }
}
