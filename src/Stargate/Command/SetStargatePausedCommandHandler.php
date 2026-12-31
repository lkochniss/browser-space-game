<?php

declare(strict_types=1);

namespace App\Stargate\Command;

use App\Common\Interface\CommandHandlerInterface;
use App\Stargate\Model\Stargate;
use App\Stargate\Service\StargateService;

class SetStargatePausedCommandHandler implements CommandHandlerInterface
{
    public function __construct(private StargateService $stargates)
    {
    }

    public function __invoke(SetStargatePausedCommand $command): Stargate
    {
        return $this->stargates->setPaused($command->playerId, $command->paused);
    }
}
