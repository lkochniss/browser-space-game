<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

/**
 * T-332: Ein Zwischenstopp in der Flugvorschau.
 */
final readonly class StopView
{
    /**
     * @param string             $label   Name mit Planetentyp
     * @param array<string, int> $refuels was die ganze Flotte dort tankt, Name => Menge
     * @param bool               $isShort der Bestand reicht heute nicht, die Flotte müsste dort warten
     */
    public function __construct(
        public string $label,
        public array $refuels,
        public bool $isShort,
    ) {
    }
}
