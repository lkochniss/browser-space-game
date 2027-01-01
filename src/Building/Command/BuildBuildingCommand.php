<?php

declare(strict_types=1);

namespace App\Building\Command;

use App\Building\Model\Building;
use App\Building\Model\BuildOrder;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandInterface;
use App\Planet\ValueObject\PlanetId;
use App\Resource\ValueObject\StorageKind;

/**
 * @implements CommandInterface<Building|BuildOrder>
 */
class BuildBuildingCommand implements CommandInterface
{
    public function __construct(
        public PlanetId $planetId,
        public BuildingType $type,
        /** T-257: nur beim Depot, dort Pflicht. */
        public ?StorageKind $storageKind = null,
    ) {
    }
}
