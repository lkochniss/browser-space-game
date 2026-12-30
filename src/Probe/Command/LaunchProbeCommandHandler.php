<?php

declare(strict_types=1);

namespace App\Probe\Command;

use App\Common\Interface\CommandHandlerInterface;
use App\Probe\Model\Probe;
use App\Probe\Service\LaunchProbeCommandService;

class LaunchProbeCommandHandler implements CommandHandlerInterface
{
    public function __construct(private LaunchProbeCommandService $service)
    {
    }

    public function __invoke(LaunchProbeCommand $command): Probe
    {
        return $this->service->__invoke($command->playerId, $command->probeId, $command->systemId);
    }
}
