<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

/**
 * T-315: Vorschau eines Flugs vor dem Start.
 */
final readonly class FlightPreview
{
    /**
     * @param int          $supplies Verbrauch je Schiff und je Wasser, Nahrung und Sauerstoff
     * @param list<string> $stops    Zwischenstopps in Flugrichtung
     */
    public function __construct(
        public string $durationLabel,
        public int $ticks,
        public int $supplies,
        public array $stops,
    ) {
    }
}
