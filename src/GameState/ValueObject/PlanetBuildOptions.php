<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

/**
 * T-200: Die Bau-Aktionen eines Planeten.
 */
final readonly class PlanetBuildOptions
{
    /**
     * @param list<BuildOption>          $builds   je Gebäudetyp
     * @param array<string, BuildOption> $upgrades Gebäude-ID => Ausbau, nur fertige Gebäude unter ihrer höchsten Stufe
     */
    public function __construct(
        public array $builds,
        public array $upgrades,
    ) {
    }
}
