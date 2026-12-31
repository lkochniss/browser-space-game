<?php

declare(strict_types=1);

namespace App\Stargate\Command;

use App\Common\Interface\CommandHandlerInterface;
use App\Stargate\Model\Stargate;
use App\Stargate\Service\StargateService;

class StartStargateStageCommandHandler implements CommandHandlerInterface
{
    public function __construct(private StargateService $stargates)
    {
    }

    public function __invoke(StartStargateStageCommand $command): Stargate
    {
        return $this->stargates->start($command->playerId, $command->stage);
    }
}
