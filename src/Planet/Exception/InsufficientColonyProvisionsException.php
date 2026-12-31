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
    /**
     * @param list<StorageTooSmall> $tooSmall T-320, T-337: Rohstoffe, deren Menge am Abflugplaneten nie zugleich liegt
     * @param list<array{ResourceType, int, int}> $shortages T-384: alle fehlenden Stoffe mit Bedarf und Bestand, der erste
     *        steht auch in $resource, $required und $available
     */
    public function __construct(
        public readonly ResourceType $resource,
        public readonly int $required,
        public readonly int $available,
        public readonly array $tooSmall = [],
        public readonly array $shortages = [],
    ) {
        parent::__construct(sprintf(
            'Colonization needs %d %s from the planet of departure (tank included): only %d available',
            $required,
            $resource->value,
            $available,
        ) . implode('', array_map(
            static fn (array $short): string => sprintf(', %d %s: only %d', $short[1], $short[0]->value, $short[2]),
            array_slice($shortages, 1),
        )) . StorageTooSmall::describe($tooSmall));
    }
}
