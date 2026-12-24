<?php

declare(strict_types=1);

namespace App\Research\Command;

use App\Common\Interface\CommandInterface;
use App\Player\ValueObject\PlayerId;
use App\Research\ValueObject\ResearchId;

/** @implements CommandInterface<null> */
readonly class RemoveQueuedResearchCommand implements CommandInterface
{
    public function __construct(
        public PlayerId $playerId,
        public ResearchId $entryId,
    ) {
    }
}
