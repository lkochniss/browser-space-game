<?php

declare(strict_types=1);

namespace App\Ship\Command;

use App\Common\Interface\CommandInterface;
use App\POI\ValueObject\PoiId;
use App\Planet\ValueObject\PlanetId;
use App\Player\ValueObject\PlayerId;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;

/**
 * T-397: Ein Bergungsschiff räumt dieses Feld allein auf den Planeten `$targetId`.
 *
 * @implements CommandInterface<Ship>
 */
class StartShuttleCommand implements CommandInterface
{
    public function __construct(
        public PlayerId $playerId,
        public ShipId $shipId,
        public PoiId $fieldId,
        public PlanetId $targetId,
    ) {
    }
}
