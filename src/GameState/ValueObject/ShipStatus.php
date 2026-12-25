<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

/**
 * T-315: Ein Schiff in der Anzeige.
 */
final readonly class ShipStatus
{
    /**
     * @param int|null    $remainingSeconds  Restzeit, solange das Schiff gebaut wird
     * @param int         $tankTicks         Ticks, die der Tank noch reicht, im Flug schon ohne den bisherigen Verbrauch
     * @param string|null $salvagingResource Rohstoff, der gerade geborgen wird
     * @param string|null $location          Liegeplatz, NULL im Flug
     * @param string|null $fleetId           Flotte des Schiffs
     */
    public function __construct(
        public string $id,
        public string $label,
        public ?int $remainingSeconds,
        public int $tankTicks,
        public int $tankCapacity,
        public ?string $salvagingResource,
        public ?string $location,
        public ?string $fleetId,
        public ?string $fleetLabel,
    ) {
    }

    public function getRemainingLabel(): ?string
    {
        return $this->remainingSeconds === null ? null : DurationLabel::fromSeconds($this->remainingSeconds);
    }

    /** Fertig und in keiner Flotte. */
    public function isFree(): bool
    {
        return $this->remainingSeconds === null && $this->fleetId === null;
    }

    /** @return 'building'|'salvaging'|'in_flight'|'ready' */
    public function getState(): string
    {
        return match (true) {
            $this->remainingSeconds !== null => 'building',
            $this->salvagingResource !== null => 'salvaging',
            $this->location === null => 'in_flight',
            default => 'ready',
        };
    }
}
