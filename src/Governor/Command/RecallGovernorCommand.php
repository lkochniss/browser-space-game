<?php

declare(strict_types=1);

namespace App\Governor\Command;

use App\Common\Interface\CommandInterface;
use App\Crew\Model\Crew;
use App\Crew\ValueObject\CrewId;
use App\Player\ValueObject\PlayerId;

/**
 * T-348: Ruft einen Gouverneur ab, er ist sofort wieder frei. Sein laufender Bau und seine Handelsrouten bleiben.
 *
 * @implements CommandInterface<Crew>
 */
readonly class RecallGovernorCommand implements CommandInterface
{
    public function __construct(
        public PlayerId $playerId,
        public CrewId $governorId,
    ) {
    }
}
