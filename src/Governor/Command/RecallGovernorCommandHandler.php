<?php

declare(strict_types=1);

namespace App\Governor\Command;

use App\Common\Interface\CommandHandlerInterface;
use App\Crew\Model\Crew;
use App\Governor\Service\GovernorPostService;

class RecallGovernorCommandHandler implements CommandHandlerInterface
{
    public function __construct(private GovernorPostService $posts)
    {
    }

    public function __invoke(RecallGovernorCommand $command): Crew
    {
        return $this->posts->recall($command->playerId, $command->governorId);
    }
}
