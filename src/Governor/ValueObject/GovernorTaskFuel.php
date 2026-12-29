<?php

declare(strict_types=1);

namespace App\Governor\ValueObject;

/** T-349: Wasser, Nahrung und Sauerstoff, die die Flüge einer Aufgabe die Kolonie kosten, von jedem gleich viel. */
final readonly class GovernorTaskFuel
{
    /**
     * @param int $perTrip für einen Hin- und Rückflug. Liegt weniger hier, startet das Schiff nicht
     * @param int $perDay  für alle Flüge eines Spieltags
     */
    public function __construct(
        public int $perTrip = 0,
        public int $perDay = 0,
    ) {
    }
}
