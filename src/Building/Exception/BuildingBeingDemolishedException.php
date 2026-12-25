<?php

declare(strict_types=1);

namespace App\Building\Exception;

use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use DomainException;

/** T-261: Ein Gebäude im Abriss kann weder ausgebaut noch erneut abgerissen werden. */
final class BuildingBeingDemolishedException extends DomainException
{
    public function __construct(public readonly BuildingType $type, BuildingId $id)
    {
        parent::__construct(sprintf('%s (%s) wird gerade abgerissen.', $type->value, $id));
    }
}
