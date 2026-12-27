<?php

declare(strict_types=1);

namespace App\Governor\Command;

use App\Common\Interface\CommandInterface;
use App\Crew\ValueObject\CrewId;
use App\Governor\Model\GovernorPost;
use App\Planet\ValueObject\PlanetId;
use App\Player\ValueObject\PlayerId;

/**
 * T-348: Setzt einen freien Gouverneur auf einer eigenen Kolonie ein.
 *
 * @implements CommandInterface<GovernorPost>
 */
readonly class AssignGovernorCommand implements CommandInterface
{
    public function __construct(
        public PlayerId $playerId,
        public CrewId $governorId,
        public PlanetId $planetId,
    ) {
    }
}
