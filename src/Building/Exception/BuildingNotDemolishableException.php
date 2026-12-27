<?php

declare(strict_types=1);

namespace App\Building\Exception;

use App\Building\ValueObject\BuildingType;
use DomainException;

/** T-261: Das HQ, der letzte wirkende HUB und die letzte wirkende Eisenmine bleiben stehen. */
final class BuildingNotDemolishableException extends DomainException
{
    public function __construct(public readonly BuildingType $type)
    {
        $reason = match ($type) {
            BuildingType::HUB => ', es ist der letzte HUB',
            BuildingType::IRON_MINE => ', es ist die letzte Eisenmine',
            default => '',
        };
        parent::__construct(sprintf('%s kann nicht abgerissen werden%s.', $type->value, $reason));
    }
}
