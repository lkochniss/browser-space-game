<?php

declare(strict_types=1);

namespace App\Governor\ValueObject;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Resource\ValueObject\StorageKind;

/** T-348: Ein Neubau oder, mit `$building`, dessen Ausbau um eine Stufe. */
final readonly class GovernorProject
{
    public function __construct(
        public BuildingType $type,
        public ?Building $building = null,
        public ?StorageKind $storageKind = null,
    ) {
    }

    /** Stufe nach dem Bau. */
    public function level(): int
    {
        return ($this->building?->getLevel() ?? 0) + 1;
    }
}
