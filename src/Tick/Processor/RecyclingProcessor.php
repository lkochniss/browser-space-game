<?php

declare(strict_types=1);

namespace App\Tick\Processor;

use App\Building\Service\RecyclingTable;
use App\Building\Service\Workforce;
use App\Building\ValueObject\BuildingType;
use App\Common\Service\Randomizer;
use App\Planet\Model\Planet;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Tick\Interface\TickProcessorInterface;
use App\Tick\ValueObject\TickLength;
use DateTimeImmutable;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * T-021 RecyclingProcessor: konsumiert pro Tick `level × UNITS_PER_LEVEL` DEBRIS-Items
 * vom Planet (priorität LOW → MEDIUM → HIGH) und würfelt für jedes konsumierte Item
 * ein Resource-Output via RecyclingTable.
 *
 * Stop-Conditions:
 *  - Keine wirksame Recycling-Plant auf Planet → no-op
 *  - Keine Debris-Items auf Planet → no-op
 *
 * Fehlen Arbeiter, sinkt die Menge anteilig (T-271).
 * Was nicht ins Lager passt, verfällt (T-213).
 *
 * Zufall ist via Randomizer-Service injizierbar (Tests nutzen Stub).
 */
#[AsTaggedItem(priority: 10)]
readonly class RecyclingProcessor implements TickProcessorInterface
{
    public const UNITS_PER_LEVEL = 2;

    public function __construct(
        private RecyclingTable $table,
        private Randomizer $randomizer,
        private StockLedger $stock = new StockLedger(),
        private Workforce $workforce = new Workforce(),
    ) {
    }

    public function process(Planet $planet, ?DateTimeImmutable $now = null): void
    {
        $totalLevel = 0;
        foreach ($planet->getBuildings() as $b) {
            if ($b->getType() !== BuildingType::RECYCLING_PLANT) {
                continue;
            }
            // T-361: Eine beschädigte Anlage zählt nur anteilig.
            $totalLevel += $b->getEffectiveLevel($now) * $b->getCondition() / 100;
        }
        if ($totalLevel <= 0) {
            return;
        }

        $this->randomizer->useScope('recycling:' . $planet->getId());
        $unitsBudget = TickLength::unitsInTick(
            $totalLevel * self::UNITS_PER_LEVEL * $this->workforce->ratioOf($planet, $now),
            $now,
        );

        // Konsumiere Debris-Items in Reihenfolge LOW → MEDIUM → HIGH
        foreach ([ResourceType::DEBRIS_LOW, ResourceType::DEBRIS_MEDIUM, ResourceType::DEBRIS_HIGH] as $debrisType) {
            if ($unitsBudget <= 0) {
                break;
            }
            $available = $planet->getResourceAmount($debrisType);
            if ($available <= 0) {
                continue;
            }

            $consume = min($unitsBudget, $available);
            $this->stock->debit($planet, $debrisType, $consume);
            $unitsBudget -= $consume;

            for ($i = 0; $i < $consume; $i++) {
                $output = $this->rollOutput($debrisType);
                if ($output === null) {
                    continue;
                }
                [$resourceType, $amount] = $output;
                $this->stock->credit($planet, $resourceType, $amount, $now);
            }
        }
    }

    /**
     * @return array{0: ResourceType, 1: int}|null
     */
    private function rollOutput(ResourceType $debrisType): ?array
    {
        $entries = $this->table->entries($debrisType);
        if ($entries === []) {
            return null;
        }
        $totalWeight = 0;
        foreach ($entries as $e) {
            $totalWeight += $e['weight'];
        }
        if ($totalWeight <= 0) {
            return null;
        }
        $roll = $this->randomizer->intBetween(1, $totalWeight);
        $cumulative = 0;
        foreach ($entries as $e) {
            $cumulative += $e['weight'];
            if ($roll <= $cumulative) {
                if ($e['output'] === null) {
                    return null;
                }
                $amount = $this->randomizer->intBetween($e['minAmount'], $e['maxAmount']);

                return [$e['output'], $amount];
            }
        }

        return null;
    }
}
