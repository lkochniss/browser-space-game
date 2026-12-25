<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

/**
 * T-315: Schiffe und Schiffbau eines eigenen Planeten.
 */
final readonly class PlanetShips
{
    /**
     * @param list<ShipStatus> $ships
     * @param list<ShipOption> $options
     */
    public function __construct(
        public string $id,
        public string $label,
        public array $ships,
        public array $options,
    ) {
    }

    /** Ob es Schiffe für eine neue Flotte gibt. */
    public function hasFreeShips(): bool
    {
        return array_filter($this->ships, static fn (ShipStatus $ship): bool => $ship->isFree()) !== [];
    }
}
