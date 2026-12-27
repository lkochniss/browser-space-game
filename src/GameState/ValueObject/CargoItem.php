<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

use App\Resource\ValueObject\ResourceType;

/**
 * T-327: Ein Rohstoff, der sich umladen lässt, mit den Beständen beider Seiten.
 */
final readonly class CargoItem
{
    public function __construct(
        public ResourceType $resource,
        public int $onBoard,
        public int $onPlanet = 0,
        /** T-331: So viel käme an, wenn alles an Bord entladen wird. NULL: braucht einen Raumhafen. */
        public ?int $landing = null,
    ) {
    }
}
