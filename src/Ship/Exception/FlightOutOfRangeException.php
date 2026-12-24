<?php

declare(strict_types=1);

namespace App\Ship\Exception;

use App\Ship\ValueObject\ShipType;
use DomainException;

/**
 * T-287: Der Flug dauert länger, als ein voller Tank reicht.
 */
final class FlightOutOfRangeException extends DomainException
{
    public function __construct(
        public readonly ShipType $type,
        public readonly int $ticks,
        public readonly int $range,
        public readonly int $reserve = 0,
    ) {
        parent::__construct(sprintf(
            'Flight takes %d ticks%s, but the range of %s is only %d ticks: plan a stopover',
            $ticks,
            $reserve > 0 ? sprintf(' including %d for the way back, because ships refuel only at your own planets', $reserve) : '',
            $type->value,
            $range,
        ));
    }
}
