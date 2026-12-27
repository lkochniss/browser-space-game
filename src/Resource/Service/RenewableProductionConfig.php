<?php

declare(strict_types=1);

namespace App\Resource\Service;

use App\Building\ValueObject\BuildingType;
use App\Common\ValueObject\Rounding;
use App\Planet\Model\Planet;
use App\Resource\ValueObject\ResourceType;
use DateTimeImmutable;

/**
 * T-097a: Base-Production-Rate pro Tick und Level für Renewable-Producer.
 *
 * Mapping:
 *   WATER_RECLAIMER       → +10 WATER pro Tick × Level
 *   AGRI_DOME             → +12 FOOD pro Tick × Level
 *   ATMOSPHERIC_PROCESSOR → +6 OXYGEN pro Tick × Level
 *
 * Verbrauch zur Referenz: 100 Pop × 0.1 = 10 W/F per Tick. L1 Wasser deckt das genau, L1 Nahrung mit Surplus (T-264).
 */
class RenewableProductionConfig
{
    /**
     * @return array<int, array{building: BuildingType, resource: ResourceType, baseRate: int}>
     */
    public function entries(): array
    {
        return [
            ['building' => BuildingType::WATER_RECLAIMER, 'resource' => ResourceType::WATER, 'baseRate' => 10],
            ['building' => BuildingType::AGRI_DOME, 'resource' => ResourceType::FOOD, 'baseRate' => 12],
            ['building' => BuildingType::ATMOSPHERIC_PROCESSOR, 'resource' => ResourceType::OXYGEN, 'baseRate' => 6],
        ];
    }

    /**
     * Ertrag je Tick aus den fertigen Gebäuden, mit Strom-Drosselung (T-065) und ohne
     * Lager-Obergrenze. Gemeinsam für Produktion und Versorgungswarnung (T-259).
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
            $output += (int) Rounding::floor($totalLevel * $entry['baseRate'] * $planet->getPowerThrottleRatio($now));
        }

        return $output;
    }
}
