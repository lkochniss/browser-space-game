<?php

declare(strict_types=1);

namespace App\Fleet\ValueObject;

use App\Tick\ValueObject\TickLength;

/**
 * T-295: Dauer und Verbrauch eines Flugs. Start, Heimweg-Reserve und Vorschau rechnen damit.
 */
final readonly class FlightPlan
{
    public function __construct(
        public int $seconds,
        public int $consumptionPermille,
    ) {
    }

    public function ticks(): int
    {
        return TickLength::ticksFor($this->seconds);
    }

    /** Verbrauch aus dem Tank je Wasser, Nahrung und Sauerstoff. */
    public function supplies(): int
    {
        return Drive::suppliesFor($this->ticks(), $this->consumptionPermille);
    }
}
