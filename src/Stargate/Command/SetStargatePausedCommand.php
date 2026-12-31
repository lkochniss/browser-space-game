<?php

declare(strict_types=1);

namespace App\Stargate\Command;

use App\Common\Interface\CommandInterface;
use App\Player\ValueObject\PlayerId;
use App\Stargate\Model\Stargate;

/**
 * T-279: Pausiert die begonnene Stufe des Sternentors oder setzt sie fort. Eingeliefertes bleibt.
 *
 * @implements CommandInterface<Stargate>
 */
readonly class SetStargatePausedCommand implements CommandInterface
{
    public function __construct(
        public PlayerId $playerId,
        public bool $paused,
    ) {
    }
}
