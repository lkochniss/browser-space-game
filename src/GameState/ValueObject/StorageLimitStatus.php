<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

use App\Resource\ValueObject\ResourceType;

/** T-257: Produktionsgrenze eines Rohstoffs auf einem Planeten. */
readonly class StorageLimitStatus
{
    public function __construct(
        public ResourceType $resource,
        /** Anteil der Lagerart, 0 bis 100. */
        public int $percent,
        public int $amount,
        /** Menge, ab der die Produktion pausiert. */
        public int $limit,
        /** Vom Spieler gesetzt, nicht die Vorgabe. */
        public bool $custom,
    ) {
    }
}
