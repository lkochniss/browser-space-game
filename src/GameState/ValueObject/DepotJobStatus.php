<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

/** T-309: Laufender Neubau oder Ausbau eines Depots, angezeigt bei seiner Lagerart. */
readonly class DepotJobStatus
{
    public function __construct(
        public string $buildingId,
        /** Platz der Lagerart in m³, sobald dieser Auftrag fertig ist. */
        public int $capacityAfter,
        public int $remainingSeconds,
    ) {
    }

    public function getRemainingLabel(): string
    {
        return DurationLabel::fromSeconds($this->remainingSeconds);
    }
}
