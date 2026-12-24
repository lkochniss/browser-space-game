<?php

declare(strict_types=1);

namespace App\Resource\ValueObject;

use App\Planet\ValueObject\PlanetId;

/**
 * T-213: Rohstoffe, die wegen vollen Lagers verfallen sind. Grundlage für den
 * Hinweis an den Spieler.
 */
final readonly class StockOverflow
{
    public function __construct(
        public PlanetId $planetId,
        public ResourceType $resource,
        public int $amount,
    ) {
    }
}
