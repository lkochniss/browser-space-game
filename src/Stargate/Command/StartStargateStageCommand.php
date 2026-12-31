<?php

declare(strict_types=1);

namespace App\Stargate\Command;

use App\Common\Interface\CommandInterface;
use App\Player\ValueObject\PlayerId;
use App\Stargate\Model\Stargate;

/**
 * T-279: Beginnt eine Stufe des Sternentors. Ab dem nächsten Tick nimmt es die Güter vom Heimatplaneten.
 *
 * @implements CommandInterface<Stargate>
 */
readonly class StartStargateStageCommand implements CommandInterface
{
    public function __construct(
        public PlayerId $playerId,
        public int $stage,
    ) {
    }
}
