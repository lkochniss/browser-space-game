<?php

declare(strict_types=1);

namespace App\Ship\Exception;

use App\POI\ValueObject\PoiId;
use App\Resource\ValueObject\ResourceType;
use DomainException;

final class InvalidSalvageTargetException extends DomainException
{
    public function __construct(
        public readonly PoiId $poiId,
        public readonly string $reason,
        /** Gesetzt, wenn dem Feld der Rohstoff ausgegangen ist, sonst ist es kein Bergungsziel. */
        public readonly ?ResourceType $emptyOf = null,
    ) {
        parent::__construct(sprintf(
            'POI "%s" is not a valid salvage target: %s',
            $poiId,
            $reason,
        ));
    }
}
