<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

/** T-392: Reparatur eines beschädigten Schiffs an einem eigenen Planeten. */
final readonly class ShipRepairOption
{
    /** @param list<CargoItem> $resources */
    public function __construct(
        public array $resources,
        public string $durationLabel,
        public ?string $blocker,
    ) {
    }
}
