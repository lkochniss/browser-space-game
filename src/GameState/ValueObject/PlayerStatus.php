<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

use DateTimeImmutable;

readonly class PlayerStatus
{
    /**
     * @param list<PlanetStatus> $planets
     */
    public function __construct(
        public string $playerId,
        /** Spielzeit, zu der der Status gilt. */
        public DateTimeImmutable $now,
        public int $planetsUsed,
        public int $planetCap,
        public array $planets,
    ) {
    }
}
