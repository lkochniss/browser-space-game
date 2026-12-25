<?php

declare(strict_types=1);

namespace App\Fleet\ValueObject;

use App\Tick\ValueObject\TickLength;

/**
 * T-295: Dauer und Verbrauch eines Flugs. Start, Heimweg-Reserve und Vorschau rechnen damit.
 * T-300: Der Verbrauch rechnet ohne den Tempobonus der Effizienzforschung, sonst sparte sie doppelt.
 * T-333: Ein Flug in ein anderes System hat mehrere Abschnitte.
 */
final readonly class FlightPlan
{
    public int $seconds;

    /** Dauer ohne Rundung: sonst wirkten zwei halbe Wege mal schneller, mal langsamer als ein ganzer (T-307) */
    public float $exactSeconds;

    /** @param non-empty-list<FlightSegment> $segments */
    public function __construct(public array $segments)
    {
        $this->exactSeconds = array_sum(array_column($segments, 'exactSeconds'));
        $this->seconds = (int) max(1, round($this->exactSeconds));
    }

    public function ticks(): int
    {
        return TickLength::ticksFor($this->seconds);
    }

    /** Verbrauch aus dem Tank je Wasser, Nahrung und Sauerstoff, je Abschnitt aufgerundet. */
    public function supplies(): int
    {
        return array_sum(array_map(static fn (FlightSegment $segment): int => $segment->supplies(), $this->segments));
    }

    /**
     * Verbrauch je Tick Flugzeit (900 s), für `Fleet`. Meist weit über 1000, ein Flug hat weniger Ticks als Vorrat (T-333).
     * Abgerundet, so ergibt der ganze Flug bis 1000 Ticks genau `supplies()` und nie mehr.
     */
    public function permillePerFlownTick(): int
    {
        return intdiv($this->supplies() * Drive::FULL_CONSUMPTION * TickLength::SECONDS, $this->seconds);
    }
}
