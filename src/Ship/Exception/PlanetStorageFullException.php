<?php

declare(strict_types=1);

namespace App\Ship\Exception;

use App\Resource\ValueObject\ResourceType;
use DomainException;

/**
 * T-327: Das Web entlädt nur, was ganz ins Lager passt. Command und Konsole lassen den Rest verfallen.
 */
final class PlanetStorageFullException extends DomainException
{
    public function __construct(
        public readonly ResourceType $resourceType,
        public readonly int $requested,
        public readonly int $fits,
    ) {
        parent::__construct(sprintf(
            'Planet storage too full for %d %s: only %d fit',
            $requested,
            $resourceType->value,
            $fits,
        ));
    }
}
