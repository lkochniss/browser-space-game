<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

/**
 * T-315: Wählbare Flugziele eines Sonnensystems.
 */
final readonly class FlightTargets
{
    /** @param array<string, string> $planets Planeten-ID => Anzeigename, T-333: bei Flotten zuletzt die ID des Systems für seinen Rand */
    public function __construct(
        public string $system,
        public array $planets,
    ) {
    }
}
