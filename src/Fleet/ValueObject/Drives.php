<?php

declare(strict_types=1);

namespace App\Fleet\ValueObject;

use App\Ship\ValueObject\ShipType;

/**
 * T-295: Die beiden Antriebe, die alle Schiffe eines Spielers haben.
 */
final readonly class Drives
{
    /** @param Drive|null $interstellar NULL ohne Forschung `ftl_hyperdrive` */
    public function __construct(
        public Drive $system,
        public ?Drive $interstellar,
    ) {
    }

    /** T-301: Tankgröße je Wasser, Nahrung und Sauerstoff (beim Bergen 1 je Tick), sie wächst mit dem Sternenantrieb. */
    public function tankTicks(ShipType $ship): int
    {
        return (int) round($ship->getRangeTicks() * ($this->interstellar?->type->getTankFactor() ?? 1.0));
    }
}
