<?php

declare(strict_types=1);

namespace App\Building\Exception;

use App\Building\ValueObject\BuildingType;
use DomainException;

/** T-340: Neben einem Industriekomplex, auch im Bau oder Abriss, gibt es keine Minen. */
final class MineOnIndustrialWorldException extends DomainException
{
    public function __construct(public readonly BuildingType $type)
    {
        parent::__construct(sprintf('%s cannot be built next to an industrial complex.', $type->value));
    }
}
