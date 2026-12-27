<?php

declare(strict_types=1);

namespace App\Building\Exception;

use App\Building\ValueObject\BuildingType;
use DomainException;

/**
 * T-331: Höhere Stufen dieses Gebäudes hätten keine Wirkung, darum gibt es sie nicht (`BuildingType::getMaxLevel()`).
 */
final class BuildingMaxLevelReachedException extends DomainException
{
    public function __construct(public readonly BuildingType $type, public readonly int $maxLevel)
    {
        parent::__construct(sprintf('%s cannot be upgraded beyond level %d.', $type->value, $maxLevel));
    }
}
