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
 * T-062: Re-evaluates Population-Cap each tick using the current game-clock.
 *
 * Effekt: Sobald ein in-progress Hub durch Wall-Clock fertig wird, fließt sein Cap-Bonus
 * im nächsten Tick automatisch in `population.cap` ein. Idempotent — ein Recalc pro Tick
 * pro Planet, ohne State-Tracking.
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
                if ($building->getDemolishAt() !== null && $building->getDemolishAt() <= $now) {
                    $this->demolish($planet, $building, $now);
                }
            }
        }

        $planet->recalculatePopulationCap($now);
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
