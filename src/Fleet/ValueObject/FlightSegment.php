<?php

declare(strict_types=1);

namespace App\Fleet\ValueObject;

use App\Planet\Model\Planet;
use App\SolarSystem\Model\SolarSystem;

/**
 * T-333: Ein Abschnitt eines Flugs mit einem Antrieb.
 */
final readonly class FlightSegment
{
    /**
     * @param Planet|SolarSystem|null $to           ein System steht für seinen Rand, NULL: Planet ohne System
     * @param float                   $exactSupplies Vorrat vor Aufrunden und Ersparnis, ohne den Tempobonus der Effizienzforschung (T-300)
     * @param float                   $exactSeconds  Dauer ohne Rundung und ohne die Verkürzung durch das Sternentor (T-279), die rechnet `FlightPlan`
     */
    public function __construct(
        public FlightSegmentKind $kind,
        public Planet|SolarSystem|null $to,
        public int $seconds,
        public float $exactSupplies,
        public int $consumptionPermille,
        public float $exactSeconds,
    ) {
    }

    /** Verbrauch aus dem Tank je Wasser, Nahrung und Sauerstoff. */
    public function supplies(): int
    {
        return Drive::suppliesFor((int) ceil(round($this->exactSupplies, 3)), $this->consumptionPermille);
    }
}
