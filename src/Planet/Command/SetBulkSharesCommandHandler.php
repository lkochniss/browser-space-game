<?php

declare(strict_types=1);

namespace App\Planet\Command;

use App\Common\Interface\CommandHandlerInterface;
use App\Planet\Model\Planet;
use App\Planet\Service\SetBulkSharesCommandService;

class SetBulkSharesCommandHandler implements CommandHandlerInterface
{
    public function __construct(private SetBulkSharesCommandService $service)
    {
    }

    public function __invoke(SetBulkSharesCommand $command): Planet
    {
        return $this->service->__invoke($command->playerId, $command->planetId, $command->percents);
    }
}
