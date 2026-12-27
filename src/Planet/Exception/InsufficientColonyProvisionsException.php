<?php

declare(strict_types=1);

namespace App\Planet\Exception;

use App\Planet\ValueObject\StorageTooSmall;
use App\Resource\ValueObject\ResourceType;
use DomainException;

/**
 * T-227: Am Abflugplaneten des Kolonieschiffs fehlen die Vorräte für die Siedler.
 */
final class InsufficientColonyProvisionsException extends DomainException
{
    /** @param list<StorageTooSmall> $tooSmall T-320, T-337: Rohstoffe, deren Menge am Abflugplaneten nie zugleich liegt */
    public function __construct(
        public readonly ResourceType $resource,
        public readonly int $required,
        public readonly int $available,
        public readonly array $tooSmall = [],
    ) {
        parent::__construct(sprintf(
            'Colonization needs %d %s from the planet of departure (tank included): only %d available',
            $required,
            $resource->value,
            $available,
        ) . StorageTooSmall::describe($tooSmall));
    }
}
