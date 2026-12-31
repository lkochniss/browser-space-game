<?php

declare(strict_types=1);

namespace App\SolarSystem\ValueObject;

/** T-370: Art eines Systemclusters. */
enum ClusterKind: string
{
    /** Hier beginnen Spieler. */
    case START = 'start';
    /** Reichere Welten hinter einem Sternentor. Hier beginnt niemand. */
    case OUTER = 'outer';

    /** So viel fördert jede Mine im Vergleich zum Startcluster. */
    public function getMiningMultiplier(): float
    {
        return match ($this) {
            self::START => 1.0,
            self::OUTER => 1.5,
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::START => 'Startcluster',
            self::OUTER => 'Außencluster',
        };
    }
}
