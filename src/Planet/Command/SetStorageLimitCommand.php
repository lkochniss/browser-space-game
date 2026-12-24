<?php

declare(strict_types=1);

namespace App\Planet\Command;

use App\Common\Interface\CommandInterface;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\ValueObject\PlayerId;
use App\Resource\ValueObject\ResourceType;

/**
 * T-257: Setzt, bis zu welchem Anteil seiner Lagerart ein Rohstoff produziert wird.
 *
 * @implements CommandInterface<Planet>
 */
readonly class SetStorageLimitCommand implements CommandInterface
{
    public function __construct(
        public PlayerId $playerId,
        public PlanetId $planetId,
        public ResourceType $resource,
        /** 0 bis 100 */
        public int $percent,
    ) {
    }
}
