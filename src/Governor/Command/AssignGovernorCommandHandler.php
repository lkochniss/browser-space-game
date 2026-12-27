<?php

declare(strict_types=1);

namespace App\Governor\Command;

use App\Common\Interface\CommandHandlerInterface;
use App\Governor\Model\GovernorPost;
use App\Governor\Service\GovernorPostService;

class AssignGovernorCommandHandler implements CommandHandlerInterface
{
    public function __construct(private GovernorPostService $posts)
    {
    }

    public function __invoke(AssignGovernorCommand $command): GovernorPost
    {
        return $this->posts->appoint($command->playerId, $command->governorId, $command->planetId);
    }
}
