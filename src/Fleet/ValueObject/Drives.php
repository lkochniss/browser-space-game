<?php

declare(strict_types=1);

namespace App\Fleet\ValueObject;

use App\Ship\ValueObject\ShipType;

/**
 * T-295: Die beiden Antriebe, die alle Schiffe eines Spielers haben. T-279: Dazu die Verkürzung durch das Sternentor.
 */
final readonly class Drives
{
    /**
     * @param Drive|null $interstellar      NULL ohne Forschung `ftl_hyperdrive`
     * @param int        $flightTimePercent T-279: so viel der normalen Zeit dauert ein Flug, der Verbrauch bleibt gleich
     */
    public function __construct(
        public Drive $system,
        public ?Drive $interstellar,
        public int $flightTimePercent = 100,
    ) {
    }

    /** T-301: Tankgröße je Wasser, Nahrung und Sauerstoff (beim Bergen 1 je Tick), sie wächst mit dem Sternenantrieb. */
    public function tankTicks(ShipType $ship): int
    {
        return (int) round($ship->getRangeTicks() * ($this->interstellar?->type->getTankFactor() ?? 1.0));
    }
}
