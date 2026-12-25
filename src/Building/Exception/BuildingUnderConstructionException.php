<?php

declare(strict_types=1);

namespace App\Building\Exception;

use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use DomainException;

/**
 * T-232: Versuch, ein noch nicht fertiges Gebäude auszubauen. Sonst ließe sich
 * per Abbruch des Ausbaus die vorherige Stufe sofort fertigstellen.
 */
class BuildingUnderConstructionException extends DomainException
{
    public function __construct(public readonly BuildingType $type, BuildingId $buildingId)
    {
        parent::__construct(sprintf(
            '%s (%s) ist noch im Bau — Ausbau erst möglich, wenn der laufende Bau/Ausbau fertig ist.',
            $type->value,
            $buildingId,
        ));
    }
}
