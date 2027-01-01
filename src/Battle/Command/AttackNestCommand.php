<?php

declare(strict_types=1);

namespace App\Battle\Command;

use App\Battle\Model\Battle;
use App\Common\Interface\CommandInterface;
use App\Fleet\ValueObject\FleetId;
use App\Player\ValueObject\PlayerId;
use App\POI\ValueObject\PoiId;

/**
 * T-074: Eine eigene Flotte greift ein Piratennest in ihrem System an. Wirkt sofort.
 *
 * @implements CommandInterface<Battle>
 */
class AttackNestCommand implements CommandInterface
{
    public function __construct(
        public PlayerId $playerId,
        public FleetId $fleetId,
        public PoiId $nestId,
    ) {
    }
}
