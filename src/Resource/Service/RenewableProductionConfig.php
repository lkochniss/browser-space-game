<?php

declare(strict_types=1);

namespace App\Resource\Service;

use App\Building\ValueObject\BuildingType;
use App\Common\ValueObject\Rounding;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetType;
use App\Resource\ValueObject\ResourceType;
use DateTimeImmutable;

/**
 * T-097a: Base-Production-Rate pro Tick und Level für Renewable-Producer.
 *
 * Mapping:
 *   WATER_RECLAIMER       → +12 WATER pro Tick × Level
 *   AGRI_DOME             → +12 FOOD pro Tick × Level
 *   ATMOSPHERIC_PROCESSOR → +6 OXYGEN pro Tick × Level
 *
 * Verbrauch zur Referenz: 100 Pop × 0.1 = 10 W/F per Tick. L1 Wasser und L1 Nahrung decken das mit gleichem
 * Überschuss (T-278).
 * T-338: Das gilt auf Erdähnlichen und Ozeanwelten, sonst mal `PlanetType::getSupplyPercent()`.
 */
class RenewableProductionConfig
{
    /**
     * @return array<int, array{building: BuildingType, resource: ResourceType, baseRate: int}>
     */
    public function entries(): array
    {
        return [
            ['building' => BuildingType::WATER_RECLAIMER, 'resource' => ResourceType::WATER, 'baseRate' => 12],
            ['building' => BuildingType::AGRI_DOME, 'resource' => ResourceType::FOOD, 'baseRate' => 12],
            ['building' => BuildingType::ATMOSPHERIC_PROCESSOR, 'resource' => ResourceType::OXYGEN, 'baseRate' => 6],
        ];
    }

    /**
     * Ertrag je Tick aus den fertigen Gebäuden, mit Faktor des Planetentyps (T-338) und Strom-Drosselung (T-065),
     * ohne Lager-Obergrenze. Abgerundet wird die Summe aller Stufen. Gemeinsam für Produktion und Versorgungswarnung (T-259).
     */
    public function getOutputPerTick(Planet $planet, ResourceType $resource, ?DateTimeImmutable $now = null): int
    {
        $output = 0;
        foreach ($this->entries() as $entry) {
            if ($entry['resource'] !== $resource) {
                continue;
            }
            $totalLevel = 0;
            foreach ($planet->getBuildings() as $building) {
                if ($building->getType() === $entry['building']) {
                    $totalLevel += $building->getEffectiveLevel($now);
                }
            }
            $output += (int) Rounding::floor(
                $totalLevel * $entry['baseRate'] * $planet->getType()->getSupplyPercent($resource) / 100 * $planet->getPowerThrottleRatio($now),
            );
        }

        return $output;
    }

    /** @return array<string, int> T-338: BuildingType-Wert => Ertrag in Prozent auf diesem Planetentyp */
    public function getPercentByBuilding(PlanetType $type): array
    {
        $percent = [];
        foreach ($this->entries() as $entry) {
            $percent[$entry['building']->value] = $type->getSupplyPercent($entry['resource']);
        }

        return $percent;
    }
}
