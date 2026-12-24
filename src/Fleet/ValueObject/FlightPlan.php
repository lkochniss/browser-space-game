<?php

declare(strict_types=1);

namespace App\Fleet\ValueObject;

use App\Tick\ValueObject\TickLength;

/**
 * T-295: Dauer und Verbrauch eines Flugs. Start, Heimweg-Reserve und Vorschau rechnen damit.
 * T-300: Der Verbrauch zählt die Ticks ohne den Tempobonus der Effizienzforschung, sonst sparte sie doppelt.
 */
final readonly class FlightPlan
{
    /** @param float $exactSeconds Dauer ohne Rundung: sonst wirkten zwei halbe Wege mal schneller, mal langsamer als ein ganzer (T-307) */
    public function __construct(
        public int $seconds,
        public int $secondsWithoutEfficiency,
        public int $consumptionPermille,
        public float $exactSeconds,
    ) {
    }

    public function ticks(): int
    {
        return TickLength::ticksFor($this->seconds);
    }

    /** Verbrauch aus dem Tank je Wasser, Nahrung und Sauerstoff. */
    public function supplies(): int
    {
        return Drive::suppliesFor(TickLength::ticksFor($this->secondsWithoutEfficiency), $this->consumptionPermille);
    }

    /**
     * Verbrauch je geflogenem Tick, für `Fleet`: Ankunft und Abbruch zählen Flugticks. Abgerundet, so ergibt
     * der ganze Flug bis 1000 Ticks genau `supplies()` und nie mehr.
     */
    public function permillePerFlownTick(): int
    {
        return intdiv($this->supplies() * Drive::FULL_CONSUMPTION, max(1, $this->ticks()));
    }
}
