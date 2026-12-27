<?php

declare(strict_types=1);

namespace App\Building\Service;

use App\Building\ValueObject\BuildingType;
use LogicException;

class BuildingDurationConfig
{
    /** T-311: Ein Neubau dauert 1/30 der Base-Bauzeit. Alle Base-Werte sind durch 30 teilbar. */
    private const int EARLY_DIVISOR = 30;

    /** @var array<string, int> Base-Bauzeit in Sekunden je BuildingType */
    private array $baseDurationSeconds = [
        // Mines (5min)
        BuildingType::IRON_MINE->value => 300,
        BuildingType::COAL_MINE->value => 300,
        BuildingType::COPPER_MINE->value => 300,
        BuildingType::SILICON_MINE->value => 300,
        BuildingType::ALUMINUM_MINE->value => 300,
        BuildingType::TITANIUM_MINE->value => 300,
        BuildingType::URANIUM_MINE->value => 300,

        // T-172: HQ heavy-Verwaltung (60min), HUB klein-Wohngebäude (15min)
        BuildingType::HQ->value => 3600,
        BuildingType::HUB->value => 900,

        // Refinement (30min)
        BuildingType::IRON_SMELTER->value => 1800,

        // T-011: Raumwerft (60min — Strategic-Building)
        BuildingType::SHIPYARD->value => 3600,

        // T-013: Probe-Lab (30min)
        BuildingType::PROBE_LAB->value => 1800,

        // T-021: Recycling-Plant (30min)
        BuildingType::RECYCLING_PLANT->value => 1800,

        // T-018: Teleskop (45min)
        BuildingType::TELESCOPE->value => 2700,

        // T-025: Research-Lab (45min)
        BuildingType::RESEARCH_LAB->value => 2700,

        // T-257: Depot, vorher Lagerhaus (15min)
        BuildingType::DEPOT->value => 900,

        // T-097a: Renewable-Producer (15min — analog Storage)
        BuildingType::WATER_RECLAIMER->value => 900,
        BuildingType::AGRI_DOME->value => 900,
        BuildingType::ATMOSPHERIC_PROCESSOR->value => 900,

        // T-064b → T-172 Rename: Construction-Yard (30min Strategic-Tier)
        BuildingType::CONSTRUCTION_YARD->value => 1800,

        // T-070 Pop-QoL-Buildings (T-182: UNIVERSITY entfernt — Wort-Mix-Up mit RESEARCH_LAB)
        BuildingType::HOSPITAL->value => 1800,        // 30min
        BuildingType::CULTURAL_CENTER->value => 1800, // 30min
        BuildingType::TEMPLE->value => 1200,          // 20min (kleines QoL)

        // T-067 Tier-2 Mines (5min — wie Tier-1-Mines)
        BuildingType::PLASTIC_RESIN_MINE->value => 300,
        BuildingType::TRITIUM_MINE->value => 300,

        // T-067 Tier-2 Refineries (Bars 30min, Compounds 35-60min)
        BuildingType::ALUMINUM_REFINERY->value => 1800,
        BuildingType::COPPER_REFINERY->value => 1800,
        BuildingType::TITANIUM_REFINERY->value => 1800,
        BuildingType::STEEL_SMELTER->value => 1800,
        BuildingType::CHIP_FAB->value => 2400,         // 40min — Hightech
        BuildingType::COMPOSITE_PLANT->value => 2100,  // 35min
        BuildingType::HULL_FOUNDRY->value => 3600,     // 60min — Heavy
        BuildingType::SHIELD_ASSEMBLER->value => 2700, // 45min

        // T-104a Crew-Foundation
        BuildingType::ACADEMY->value => 3600,           // 60min — heavy-Infrastructure
        BuildingType::OFFICER_QUARTERS->value => 2400,  // 40min

        // T-068 Defense-Buildings
        BuildingType::PLANETARY_SHIELD->value => 3600,  // 60min — heavy strategic
        BuildingType::DEFENSE_TURRET->value => 1500,    // 25min
        BuildingType::SENSOR_ARRAY->value => 1800,      // 30min
        BuildingType::AA_BATTERY->value => 1500,        // 25min

        // T-331: Raumhafen (30min)
        BuildingType::SPACEPORT->value => 1800,

        // T-340: Industriekomplex (60min, wie Raumwerft)
        BuildingType::INDUSTRIAL_COMPLEX->value => 3600,
    ];

    /**
     * Returns construction duration in seconds.
     *
     * - $currentLevel = 0 → initial build (base / 30)
     * - $currentLevel = N → upgrade from N to N+1
     *
     * T-311: min(base / 30 × 3^N, base × 2^N). Die ersten Stufen dauern Sekunden,
     * ab N = 9 gilt base × 2^N.
     */
    public function getDurationSeconds(BuildingType $type, int $currentLevel = 0): int
    {
        if (!isset($this->baseDurationSeconds[$type->value])) {
            throw new LogicException(sprintf('No duration configured for "%s"', $type->value));
        }
        if ($currentLevel < 0) {
            throw new LogicException(sprintf('currentLevel must be >= 0, got %d', $currentLevel));
        }

        $base = $this->baseDurationSeconds[$type->value];

        // 3^N wird ab N = 40 zu float, ist dann aber immer der größere Wert: min() liefert den int.
        return min(
            intdiv($base, self::EARLY_DIVISOR) * (3 ** $currentLevel),
            $base * (2 ** $currentLevel),
        );
    }
}
