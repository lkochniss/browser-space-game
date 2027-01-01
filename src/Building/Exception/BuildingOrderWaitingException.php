<?php

declare(strict_types=1);

namespace App\Building\Exception;

use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Building\ValueObject\BuildJob;
use DomainException;

/** T-365: Für dieses Gebäude wartet schon ein Auftrag, der sich mit dem neuen nicht verträgt. */
class BuildingOrderWaitingException extends DomainException
{
    public function __construct(
        public readonly BuildingType $type,
        public readonly BuildingId $buildingId,
        public readonly BuildJob $waiting,
    ) {
        parent::__construct(sprintf('Building %s (%s) already has a waiting %s order.', $buildingId, $type->value, $waiting->value));
    }
}
