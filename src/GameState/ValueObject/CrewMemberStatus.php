<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

/** T-348: Ein Mitglied des Kaders für die Anzeige. */
final readonly class CrewMemberStatus
{
    /**
     * @param string|null $planetId Amtssitz eines Gouverneurs
     * @param string|null $place    Planet oder Schiff, für das es eingeteilt ist
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $status,
        public ?string $place = null,
        public ?string $planetId = null,
        public ?int $remainingSeconds = null,
    ) {
    }

    public function getRemainingLabel(): string
    {
        return DurationLabel::fromSeconds($this->remainingSeconds ?? 0);
    }
}
