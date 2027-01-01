<?php

declare(strict_types=1);

namespace App\Building\Command;

use App\Building\ValueObject\BuildingId;
use App\Common\Interface\CommandInterface;
use App\Planet\ValueObject\PlanetId;

/**
 * T-365: Entfernt einen wartenden Bauauftrag.
 *
 * @implements CommandInterface<null>
 */
readonly class RemoveBuildOrderCommand implements CommandInterface
{
    public function __construct(
        public PlanetId $planetId,
        public BuildingId $orderId,
    ) {
    }
}
