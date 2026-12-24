<?php

declare(strict_types=1);

namespace App\Fleet\ValueObject;

use App\Planet\Model\Planet;

/** T-307: Eine Etappe ohne Halt. */
final readonly class FlightLeg
{
    public function __construct(
        public Planet $target,
        public FlightPlan $flight,
    ) {
    }
}
