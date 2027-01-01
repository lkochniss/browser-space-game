<?php

declare(strict_types=1);

namespace App\Tick\Processor;

use App\Building\Model\Building;
use App\Building\Service\DemolitionRefund;
use App\Planet\Model\Planet;
use App\Resource\Service\StockLedger;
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
        private DemolitionRefund $refund = new DemolitionRefund(),
        private StockLedger $stock = new StockLedger(),
    ) {
    }

    /** @param bool $demolish FALSE: fertige Abrisse bleiben stehen */
    public function process(Planet $planet, ?DateTimeImmutable $now = null, bool $demolish = true): void
    {
        if ($now !== null && $demolish) {
            foreach ($planet->getBuildings()->toArray() as $building) {
                if ($this->isDemolished($building, $now)) {
                    $this->demolish($planet, $building, $now);
                }
            }
        }

        $planet->recalculatePopulationCap($now);
    }

    /** T-313: Würde `process()` an diesem Planeten etwas ändern? */
    public function isDue(Planet $planet, DateTimeImmutable $now, bool $demolish = true): bool
    {
        foreach ($demolish ? $planet->getBuildings() : [] as $building) {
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
        $refund = $this->refund->of($building);

        // Erst entfernen (orphanRemoval löscht), dann erstatten: die Lagergrenze gilt ohne das Gebäude.
        $planet->getBuildings()->removeElement($building);
        $this->stock->releasePopulation($planet, $refund->populationCost);
        foreach (StorageKind::cases() as $kind) {
            $this->stock->expireOverCapacity($planet, $kind, $building->getBuiltStorageVolume($kind), $now);
        }
        foreach ($refund->iterateResources() as [$resourceType, $amount]) {
            $this->stock->credit($planet, $resourceType, $amount, $now);
        }
    }
}
