<?php

declare(strict_types=1);

namespace App\Building\Service;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingCost;

/**
 * T-261, T-336: Was ein fertiger Abriss zurückgibt: je Rohstoff die Hälfte (abgerundet) aller
 * bezahlten Stufen und die gebundene Bevölkerung. Gutschrift und Anzeige nutzen dieselbe Rechnung.
 */
readonly class DemolitionRefund
{
    public function __construct(private BuildingCostConfig $costConfig = new BuildingCostConfig())
    {
    }

    public function of(Building $building): BuildingCost
    {
        $paid = [];
        $population = 0;
        for ($level = $building->getLevel() - $building->getPaidLevels(); $level < $building->getLevel(); ++$level) {
            $cost = $this->costConfig->getCost($building->getType(), $level);
            foreach ($cost->iterateResources() as [$resourceType, $amount]) {
                $paid[$resourceType->value] = ($paid[$resourceType->value] ?? 0) + $amount;
            }
            $population += $cost->populationCost;
        }

        return new BuildingCost(array_map(static fn (int $amount): int => intdiv($amount, 2), $paid), $population);
    }
}
