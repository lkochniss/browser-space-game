<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

use App\Resource\ValueObject\ResourceType;

/** T-350: Ein Schiff mit Fracht, die sich abwerfen lässt. */
final readonly class JettisonShip
{
    /**
     * @param list<array{resource: ResourceType, onBoard: int, max: int}> $cargo `max` 0: braucht die Flotte selbst
     */
    public function __construct(
        public string $id,
        public string $label,
        public array $cargo,
    ) {
    }
}
