<?php

declare(strict_types=1);

namespace App\Fleet\Command;

use App\Common\Interface\CommandInterface;
use App\Fleet\Model\Fleet;
use App\Fleet\ValueObject\FleetId;
use App\Player\ValueObject\PlayerId;

/**
 * T-307: Beendet einen Flug mit Zwischenstopps am nächsten eigenen Planeten. Kolonieflüge: `AbortColonyFlightCommand`.
 *
 * @implements CommandInterface<Fleet>
 */
class AbortFlightCommand implements CommandInterface
{
    public function __construct(
        public PlayerId $playerId,
        public FleetId $fleetId,
    ) {
    }
}
