<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

/**
 * T-363: Eine Systemsonde in der Anzeige.
 */
final readonly class ProbeStatus
{
    /**
     * @param int|null    $remainingSeconds Restzeit, solange die Sonde gebaut wird oder fliegt
     * @param string|null $location         Bauplanet, NULL im Flug
     * @param string|null $targetId         Zielsystem im Flug
     */
    public function __construct(
        public string $id,
        public string $label,
        public ?int $remainingSeconds,
        public ?string $location,
        public ?string $targetId,
        public ?string $target,
    ) {
    }

    public function getRemainingLabel(): ?string
    {
        return $this->remainingSeconds === null ? null : DurationLabel::fromSeconds($this->remainingSeconds);
    }

    /** @return 'building'|'in_flight'|'ready' */
    public function getState(): string
    {
        return match (true) {
            $this->targetId !== null => 'in_flight',
            $this->remainingSeconds !== null => 'building',
            default => 'ready',
        };
    }
}
