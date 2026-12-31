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
     * @param array<string, DemolishOption> $demolitions Gebäude-ID => Abriss, nur fertige Gebäude ohne laufenden Abriss (T-336)
     * @param array<string, RepairOption> $repairs Gebäude-ID => Reparatur, nur beschädigte fertige Gebäude ohne laufenden Abriss (T-361)
     */
    public function __construct(
        public array $builds,
        public array $upgrades,
        public array $demolitions,
        public array $repairs = [],
    ) {
    }
}
