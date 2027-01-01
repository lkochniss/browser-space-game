<?php

declare(strict_types=1);

namespace App\Battle\Command;

use App\Battle\Model\Battle;
use App\Battle\Service\AttackNestCommandService;
use App\Common\Interface\CommandHandlerInterface;

class AttackNestCommandHandler implements CommandHandlerInterface
{
    public function __construct(private AttackNestCommandService $service)
    {
    }

    public function __invoke(AttackNestCommand $command): Battle
    {
        return $this->service->__invoke($command->playerId, $command->fleetId, $command->nestId);
    }
}
