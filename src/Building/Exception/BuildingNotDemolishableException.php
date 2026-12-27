<?php

declare(strict_types=1);

namespace App\Building\Exception;

use App\Building\ValueObject\BuildingType;
use DomainException;

/**
 * T-261: Das HQ, der letzte wirkende HUB und die letzte wirkende Eisenmine bleiben stehen.
 * T-340: Die letzte Eisenmine einer Kolonie mit Raumhafen darf weg, der Raumhafen einer Industriewelt nicht.
 */
final class BuildingNotDemolishableException extends DomainException
{
    public function __construct(public readonly BuildingType $type)
    {
        $reason = match ($type) {
            BuildingType::HUB => ', es ist der letzte HUB',
            BuildingType::IRON_MINE => ', es ist die letzte Eisenmine',
            BuildingType::SPACEPORT => ', der Industriekomplex braucht ihn',
            default => '',
        };
        parent::__construct(sprintf('%s kann nicht abgerissen werden%s.', $type->value, $reason));
    }
}
