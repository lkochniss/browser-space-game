<?php

declare(strict_types=1);

namespace App\Building\Command;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Common\Interface\CommandInterface;
use App\Planet\ValueObject\PlanetId;

/**
 * T-068, T-361: Stellt ein beschädigtes Gebäude voll wieder her. Kosten siehe `RepairBuildingCommandService::getCost()`.
 *
 * @implements CommandInterface<Building>
 */
class RepairBuildingCommand implements CommandInterface
{
    public function __construct(
        public PlanetId $planetId,
        public BuildingId $buildingId,
    ) {
    }
}
