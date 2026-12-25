<?php

declare(strict_types=1);

namespace App\Fleet\ValueObject;

use App\Planet\Model\Planet;
use App\SolarSystem\Model\SolarSystem;
use App\Tick\ValueObject\TickLength;

/**
 * T-333: Ein Abschnitt eines Flugs mit einem Antrieb.
 */
final readonly class FlightSegment
{
    /**
     * @param Planet|SolarSystem|null $to           ein System steht für seinen Rand, NULL: Planet ohne System
     * @param float                   $exactSeconds Dauer ohne Rundung
     */
    public function __construct(
        public FlightSegmentKind $kind,
        public Planet|SolarSystem|null $to,
        public int $seconds,
        public int $secondsWithoutEfficiency,
        public int $consumptionPermille,
        public float $exactSeconds,
    ) {
    }

    /** Verbrauch aus dem Tank je Wasser, Nahrung und Sauerstoff. */
    public function supplies(): int
    {
        return Drive::suppliesFor(TickLength::ticksFor($this->secondsWithoutEfficiency), $this->consumptionPermille);
    }
}
