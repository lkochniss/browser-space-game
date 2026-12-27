<?php

declare(strict_types=1);

namespace App\Ship\Exception;

use App\Resource\ValueObject\ResourceType;
use DomainException;

/**
 * T-331: Ohne fertigen Raumhafen lassen sich auf einem Planeten nur Grundstoffe entladen.
 */
final class SpaceportRequiredException extends DomainException
{
    public function __construct(public readonly ResourceType $resourceType)
    {
        parent::__construct(sprintf(
            'No finished spaceport on this planet: %s stays on board, only water, food, oxygen, ores, coal and silicon can be unloaded.',
            $resourceType->value,
        ));
    }
}
