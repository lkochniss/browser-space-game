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
    /** @param list<StorageTooSmall> $tooSmall T-320: Rohstoffe, deren Menge der Abflugplanet gar nicht lagern kann */
    public function __construct(
        public readonly ResourceType $resource,
        public readonly int $required,
        public readonly int $available,
        public readonly array $tooSmall = [],
    ) {
        $message = sprintf(
            'Colonization needs %d %s from the planet of departure (tank included): only %d available',
            $required,
            $resource->value,
            $available,
        );
        foreach ($tooSmall as $storage) {
            $message .= sprintf(
                '. Storage too small: %s holds at most %d %s, %d needed, expand it with a depot',
                $storage->resource->getStorageKind()->getLabel(),
                $storage->storable,
                $storage->resource->value,
                $storage->required,
            );
        }
        parent::__construct($message);
    }
}
