<?php

declare(strict_types=1);

namespace App\Planet\Command;

use App\Common\Interface\CommandInterface;
use App\Fleet\Model\Fleet;
use App\Fleet\ValueObject\FleetId;
use App\Player\ValueObject\PlayerId;

/**
 * T-294: Das Kolonieschiff dreht um und bringt die Ladung zum Abflugplaneten zurück.
 *
 * @implements CommandInterface<Fleet>
 */
class AbortColonyFlightCommand implements CommandInterface
{
    public function __construct(
        public PlayerId $playerId,
        public FleetId $fleetId,
    ) {
    }
}
