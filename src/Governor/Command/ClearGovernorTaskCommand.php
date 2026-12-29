<?php

declare(strict_types=1);

namespace App\Governor\Command;

use App\Common\Interface\CommandInterface;
use App\Crew\ValueObject\CrewId;
use App\Governor\Model\GovernorPost;
use App\Player\ValueObject\PlayerId;

/**
 * T-349: Löscht die Aufgabe eines Gouverneurs. Seine Route dafür läuft aus. Ohne Aufgabe passiert nichts.
 *
 * @implements CommandInterface<GovernorPost>
 */
readonly class ClearGovernorTaskCommand implements CommandInterface
{
    public function __construct(
        public PlayerId $playerId,
        public CrewId $governorId,
    ) {
    }
}
