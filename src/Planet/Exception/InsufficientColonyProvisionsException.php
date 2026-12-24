<?php

declare(strict_types=1);

namespace App\Planet\Exception;

use App\Resource\ValueObject\ResourceType;
use DomainException;

/**
 * T-227: Am Heimatplaneten des Kolonieschiffs fehlen die Vorräte für die Siedler.
 */
final class InsufficientColonyProvisionsException extends DomainException
{
    public function __construct(
        public readonly ResourceType $resource,
        public readonly int $required,
        public readonly int $available,
    ) {
        parent::__construct(sprintf(
            'Colonization needs %d %s from the ship\'s home planet: only %d available',
            $required,
            $resource->value,
            $available,
        ));
    }
}
