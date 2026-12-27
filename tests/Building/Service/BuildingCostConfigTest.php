<?php

declare(strict_types=1);

namespace App\Tests\Building\Service;

use App\Building\Service\BuildingCostConfig;
use App\Building\ValueObject\BuildingType;
use App\Common\Service\SoftCapConfig;
use App\Resource\ValueObject\ResourceType;
use LogicException;
use PHPUnit\Framework\TestCase;

final class BuildingCostConfigTest extends TestCase
{
    public function test_initial_cost_is_base(): void
    {
        $config = new BuildingCostConfig();
        $cost = $config->getCost(BuildingType::IRON_MINE);

        self::assertSame(50, $cost->resources[ResourceType::IRON_ORE->value]);
        self::assertSame(5, $cost->populationCost);
    }

    public function test_level_0_equals_initial(): void
    {
        $config = new BuildingCostConfig();
        self::assertEquals(
            $config->getCost(BuildingType::IRON_MINE),
            $config->getCost(BuildingType::IRON_MINE, currentLevel: 0),
        );
    }

    public function test_upgrade_from_level_1_doubles_cost(): void
    {
        $config = new BuildingCostConfig();
        $cost = $config->getCost(BuildingType::IRON_MINE, currentLevel: 1);

        // base 50 * 2^1 = 100; pop bleibt 5 (T-304)
        self::assertSame(100, $cost->resources[ResourceType::IRON_ORE->value]);
        self::assertSame(5, $cost->populationCost);
    }

    public function test_upgrade_from_level_5_uses_32x_multiplier(): void
    {
        $config = new BuildingCostConfig();
        $cost = $config->getCost(BuildingType::HQ, currentLevel: 5);

        // T-172: HQ base = 200 Iron + 100 Coal * 32, Pop bleibt 20 (T-304):
        self::assertSame(6400, $cost->resources[ResourceType::IRON_ORE->value]);
        self::assertSame(3200, $cost->resources[ResourceType::COAL->value]);
        self::assertSame(20, $cost->populationCost);
    }

    public function test_negative_level_throws(): void
    {
        $config = new BuildingCostConfig();

        $this->expectException(LogicException::class);
        $config->getCost(BuildingType::IRON_MINE, currentLevel: -1);
    }

    /** T-304: Rohstoffe verdoppeln sich weiter, die Arbeiter nicht. */
    public function test_every_level_binds_as_many_workers_as_the_new_build(): void
    {
        $config = new BuildingCostConfig();
        foreach (BuildingType::cases() as $type) {
            $base = $config->getCost($type);
            foreach ([1, 5, 10, 50] as $level) {
                self::assertSame($base->populationCost, $config->getCost($type, $level - 1)->populationCost, "$type->value L$level");
            }
        }
        foreach ([1 => 50, 5 => 800, 10 => 25_600] as $level => $iron) {
            $cost = $config->getCost(BuildingType::IRON_MINE, $level - 1);
            self::assertSame([$iron, 5], [$cost->resources[ResourceType::IRON_ORE->value], $cost->populationCost], "Stufe $level");
        }
    }

    public function test_shipyard_cost_at_level_0(): void
    {
        $config = new BuildingCostConfig();
        $cost = $config->getCost(BuildingType::SHIPYARD);

        self::assertSame(500, $cost->resources[ResourceType::IRON_ORE->value]);
        self::assertSame(100, $cost->resources[ResourceType::COAL->value]);
        self::assertSame(200, $cost->resources[ResourceType::ALUMINUM_ORE->value]);
        self::assertSame(50, $cost->resources[ResourceType::TITANIUM_ORE->value]);
        self::assertSame(30, $cost->populationCost);
    }

    public function test_shipyard_upgrade_doubles_at_level_1(): void
    {
        $config = new BuildingCostConfig();
        $cost = $config->getCost(BuildingType::SHIPYARD, currentLevel: 1);

        self::assertSame(1000, $cost->resources[ResourceType::IRON_ORE->value]);
        self::assertSame(200, $cost->resources[ResourceType::COAL->value]);
        self::assertSame(400, $cost->resources[ResourceType::ALUMINUM_ORE->value]);
        self::assertSame(100, $cost->resources[ResourceType::TITANIUM_ORE->value]);
        self::assertSame(30, $cost->populationCost);
    }

    /** T-339 */
    public function test_planetary_shield_needs_shield_modules(): void
    {
        self::assertSame([
            ResourceType::STEEL->value => 800,
            ResourceType::CHIP->value => 100,
            ResourceType::COMPOSITE->value => 50,
            ResourceType::SHIELD_MODULE->value => 20,
        ], (new BuildingCostConfig())->getCost(BuildingType::PLANETARY_SHIELD)->resources);
    }

    public function test_probe_lab_cost_at_level_0(): void
    {
        $config = new BuildingCostConfig();
        $cost = $config->getCost(BuildingType::PROBE_LAB);

        self::assertSame(200, $cost->resources[ResourceType::IRON_ORE->value]);
        self::assertSame(100, $cost->resources[ResourceType::SILICON->value]);
        self::assertSame(50, $cost->resources[ResourceType::COPPER_ORE->value]);
        self::assertSame(15, $cost->populationCost);
    }

    public function test_research_lab_level_1_costs_iron_only(): void
    {
        $cost = (new BuildingCostConfig())->getCost(BuildingType::RESEARCH_LAB);

        self::assertSame([ResourceType::IRON_ORE->value => 200], $cost->resources);
        self::assertSame(15, $cost->populationCost);
    }

    public function test_research_lab_upgrade_keeps_silicon_and_copper(): void
    {
        $cost = (new BuildingCostConfig())->getCost(BuildingType::RESEARCH_LAB, currentLevel: 1);

        self::assertSame([
            ResourceType::IRON_ORE->value => 400,
            ResourceType::SILICON->value => 200,
            ResourceType::COPPER_ORE->value => 100,
        ], $cost->resources);
        self::assertSame(15, $cost->populationCost);
    }

    public function test_research_lab_upgrade_costs_are_unchanged_for_all_levels(): void
    {
        $config = new BuildingCostConfig();
        $softCap = new SoftCapConfig();

        // Vor T-251 galt für jede Stufe: 200/100/50 (Pop 15) × 2^Level × Soft-Cap
        for ($level = 1; $level <= 30; $level++) {
            $factor = (2 ** $level) * $softCap->buildingCostMultiplier($level);
            $cost = $config->getCost(BuildingType::RESEARCH_LAB, $level);

            self::assertSame([
                ResourceType::IRON_ORE->value => (int) ceil(200 * $factor),
                ResourceType::SILICON->value => (int) ceil(100 * $factor),
                ResourceType::COPPER_ORE->value => (int) ceil(50 * $factor),
            ], $cost->resources, 'Level ' . $level);
            self::assertSame(15, $cost->populationCost, 'Level ' . $level);
        }
    }
}
