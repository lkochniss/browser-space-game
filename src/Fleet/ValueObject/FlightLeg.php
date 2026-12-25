<?php

declare(strict_types=1);

namespace App\Fleet\ValueObject;

use App\Planet\Model\Planet;
use App\SolarSystem\Model\SolarSystem;

/** T-307: Eine Etappe ohne Halt. T-333: Ein System als Ziel steht für seinen Rand. */
final readonly class FlightLeg
{
    public function __construct(
        public Planet|SolarSystem $target,
        public FlightPlan $flight,
    ) {
    }
}
