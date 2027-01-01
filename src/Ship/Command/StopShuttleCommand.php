<?php

declare(strict_types=1);

namespace App\Ship\Command;

use App\Common\Interface\CommandInterface;
use App\Player\ValueObject\PlayerId;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;

/**
 * T-397: Beendet das Pendeln. Ohne Auftrag passiert nichts.
 *
 * @implements CommandInterface<Ship>
 */
class StopShuttleCommand implements CommandInterface
{
    public function __construct(
        public PlayerId $playerId,
        public ShipId $shipId,
    ) {
    }
}
