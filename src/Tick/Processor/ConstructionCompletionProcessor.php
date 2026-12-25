<?php

declare(strict_types=1);

namespace App\Tick\Processor;

use App\Building\Model\Building;
use App\Building\Service\BuildingCostConfig;
use App\Planet\Model\Planet;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Tick\Interface\TickProcessorInterface;
use DateTimeImmutable;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * T-062: Berechnet die Einwohnergrenze zur Spielzeit neu, damit ein fertiger HUB zählt. Idempotent.
 *
 * T-313: Läuft im Tick und über `ConstructionCompletionService` auch beim Laden und vor Bauaktionen.
 *
 * T-261: Entfernt außerdem fertig abgerissene Gebäude und erstattet die Hälfte der
 * bezahlten Rohstoffe. Was ohne das Gebäude nicht mehr ins Lager passt, verfällt.
 *
 * Reihenfolge in TickEngine: ZUERST (vor Production/Refinement/Consumption), damit
 * neu fertige Buildings im selben Tick wirken.
 */
#[AsTaggedItem(priority: 70)]
readonly class ConstructionCompletionProcessor implements TickProcessorInterface
{
    public function __construct(
        private BuildingCostConfig $costConfig = new BuildingCostConfig(),
        private StockLedger $stock = new StockLedger(),
    ) {
    }

    public function process(Planet $planet, ?DateTimeImmutable $now = null): void
    {
        if ($now !== null) {
            foreach ($planet->getBuildings()->toArray() as $building) {
                if ($this->isDemolished($building, $now)) {
                    $this->demolish($planet, $building, $now);
                }
            }
        }

        $planet->recalculatePopulationCap($now);
    }

    /** T-313: Würde `process()` an diesem Planeten etwas ändern? */
    public function isDue(Planet $planet, DateTimeImmutable $now): bool
    {
        foreach ($planet->getBuildings() as $building) {
            if ($this->isDemolished($building, $now)) {
                return true;
            }
        }

        return $planet->getPopulation()->getCap() !== $planet->computePopulationCap($now);
    }

    private function isDemolished(Building $building, DateTimeImmutable $now): bool
    {
        return $building->getDemolishAt() !== null && $building->getDemolishAt() <= $now;
    }

    private function demolish(Planet $planet, Building $building, DateTimeImmutable $now): void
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

        // Erst entfernen (orphanRemoval löscht), dann erstatten: die Lagergrenze gilt ohne das Gebäude.
        $planet->getBuildings()->removeElement($building);
        $this->stock->releasePopulation($planet, $population);
        foreach (StorageKind::cases() as $kind) {
            $this->stock->expireOverCapacity($planet, $kind, $building->getBuiltStorageVolume($kind), $now);
        }
        foreach ($paid as $resource => $amount) {
            $this->stock->credit($planet, ResourceType::from($resource), intdiv($amount, 2), $now);
        }
    }
}
