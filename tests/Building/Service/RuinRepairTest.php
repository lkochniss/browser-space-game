<?php

declare(strict_types=1);

namespace App\Tests\Building\Service;

use App\Building\Command\RepairBuildingCommand;
use App\Building\Command\UpgradeBuildingCommand;
use App\Building\Exception\BuildingNotDamagedException;
use App\Building\Exception\BuildingUnderConstructionException;
use App\Building\Exception\InsufficientResourcesException;
use App\Building\Model\Building;
use App\Building\Service\BuildingCostConfig;
use App\Building\Service\DemolitionRefund;
use App\Building\Service\RepairBuildingCommandService;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Planet\Model\Planet;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Planet\RuinWorld;
use PHPUnit\Framework\Attributes\DataProvider;

/** T-361: Reparatur verfallener Gebäude. */
final class RuinRepairTest extends IntegrationTestCase
{
    use RuinWorld;

    private Planet $colony;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startWorld();
        $player = $this->playerWithHome();
        $this->colony = $this->world(0, $player);
        $this->colony->getPopulation()->grow(100);
        $this->em->flush();
    }

    public function test_repair_costs_the_missing_share_sets_full_condition_and_binds_nobody(): void
    {
        $smelter = $this->damaged(BuildingType::IRON_SMELTER, 40);
        $this->stock(1000, 1000);
        $assigned = $this->colony->getPopulation()->getPositions();

        $this->repair($smelter);

        // Stufe 1 kostet 200 Erz und 100 Kohle, es fehlen 60 %.
        self::assertSame(100, $smelter->getCondition());
        self::assertSame(1000 - 120, $this->colony->getResourceAmount(ResourceType::IRON_ORE));
        self::assertSame(1000 - 60, $this->colony->getResourceAmount(ResourceType::COAL));
        self::assertSame($assigned, $this->colony->getPopulation()->getPositions());
    }

    public function test_repair_uses_the_cost_of_the_current_level_and_has_no_cooldown(): void
    {
        $smelter = $this->damaged(BuildingType::IRON_SMELTER, 70, 3);
        $level = (new BuildingCostConfig())->getCost(BuildingType::IRON_SMELTER, 2)->resources;
        self::assertGreaterThan(200, $level['iron_ore']);
        $this->stock(5000, 5000);

        $this->repair($smelter);

        $ore = (int) ceil($level['iron_ore'] * 30 / 100);
        self::assertSame(5000 - $ore, $this->colony->getResourceAmount(ResourceType::IRON_ORE));

        $smelter->decay(30);
        $this->em->flush();
        $this->repair($smelter);
        self::assertSame(5000 - 2 * $ore, $this->colony->getResourceAmount(ResourceType::IRON_ORE));
    }

    public function test_a_refused_repair_changes_nothing(): void
    {
        $smelter = $this->damaged(BuildingType::IRON_SMELTER, 40);
        $this->stock(119, 60);

        try {
            $this->repair($smelter);
            self::fail('Zu wenig Erz');
        } catch (InsufficientResourcesException) {
        }
        self::assertSame(40, $smelter->getCondition());
        self::assertSame(119, $this->colony->getResourceAmount(ResourceType::IRON_ORE));
        self::assertSame(60, $this->colony->getResourceAmount(ResourceType::COAL));

        $healthy = $this->building($this->colony, BuildingType::IRON_MINE);
        $this->expectException(BuildingNotDamagedException::class);
        $this->repair($healthy);
    }

    public function test_an_upgrade_keeps_the_condition_and_blocks_the_repair_while_it_runs(): void
    {
        $smelter = $this->damaged(BuildingType::IRON_SMELTER, 40);
        $this->stock(2000, 2000);

        $this->bus->dispatch(new UpgradeBuildingCommand($this->colony->getId(), $smelter->getId()));

        self::assertSame(2, $smelter->getLevel());
        self::assertSame(40, $smelter->getCondition());
        $this->expectException(BuildingUnderConstructionException::class);
        $this->repair($smelter);
    }

    public function test_a_defence_building_with_battle_damage_and_decay_is_restored_completely(): void
    {
        $turret = $this->building($this->colony, BuildingType::DEFENSE_TURRET, 2);
        $max = $turret->computeMaxHp();
        $turret->takeDamage(intdiv($max, 2));
        self::assertTrue($turret->decay(20));
        $this->em->flush();
        // Verfall kappt nur über dem Zustand, der Schaden bleibt.
        self::assertSame(intdiv($max, 2), $turret->getCurrentHp());
        self::assertSame(80, $turret->getCondition());
        self::assertSame(50, $turret->getOverallCondition());
        self::assertTrue($turret->decay(40));
        self::assertSame(intdiv($max * 40, 100), $turret->getCurrentHp());
        $turret->takeDamage($turret->getCurrentHp() - intdiv($max, 4));
        self::assertSame(25, $turret->getOverallCondition());
        $cost = (new BuildingCostConfig())->getCost(BuildingType::DEFENSE_TURRET, 1)->resources;
        foreach ($cost as $type => $amount) {
            $this->setStock($this->colony, ResourceType::from($type), 3000);
        }

        $this->repair($turret);

        self::assertSame($max, $turret->getCurrentHp());
        self::assertSame(100, $turret->getCondition());
        foreach ($cost as $type => $amount) {
            self::assertSame(3000 - (int) ceil($amount * 75 / 100), $this->colony->getResourceAmount(ResourceType::from($type)), $type);
        }
    }

    /** @return iterable<string, array{BuildingType, int}> */
    public static function refundCases(): iterable
    {
        foreach ([BuildingType::IRON_SMELTER, BuildingType::HUB, BuildingType::DEFENSE_TURRET] as $type) {
            foreach ([1, 3] as $level) {
                yield $type->value . ' ' . $level => [$type, $level];
            }
        }
    }

    #[DataProvider('refundCases')]
    public function test_neither_repair_before_demolition_nor_demolition_instead_of_repair_gains_resources(BuildingType $type, int $level): void
    {
        $refunds = self::getContainer()->get(DemolitionRefund::class);
        $service = self::getContainer()->get(RepairBuildingCommandService::class);
        $costs = new BuildingCostConfig();
        for ($condition = 1; $condition < 100; ++$condition) {
            $building = new Building(BuildingId::generate(), $type, $level);
            for ($paid = 0; $paid < $level; ++$paid) {
                $building->recordPaidLevel();
            }
            $building->restoreFullHp();
            $building->decay(100 - $condition);
            $damaged = $refunds->of($building)->resources;
            $repair = $service->getCost($building)->resources;
            $building->restore();
            $repaired = $refunds->of($building)->resources;
            $rebuild = $costs->getCost($type, $level - 1)->resources;

            foreach ($repaired as $resource => $amount) {
                self::assertLessThanOrEqual($damaged[$resource] ?? 0, $amount - ($repair[$resource] ?? 0), "$resource bei $condition %: reparieren, dann abreißen");
                // Oberste Stufe abreißen und neu bauen ist nie billiger als reparieren.
                $top = intdiv(intdiv($rebuild[$resource] * $condition, 100), 2);
                self::assertGreaterThanOrEqual($repair[$resource] ?? 0, $rebuild[$resource] - $top, "$resource bei $condition %: neu bauen");
            }
        }
    }

    private function damaged(BuildingType $type, int $condition, int $level = 1): Building
    {
        $building = $this->building($this->colony, $type, $level);
        $building->decay(100 - $condition);
        $this->em->flush();

        return $building;
    }

    private function stock(int $ore, int $coal): void
    {
        $this->colony->ensureResource(ResourceType::IRON_ORE)->setAmount($ore);
        $this->colony->ensureResource(ResourceType::COAL)->setAmount($coal);
        $this->em->flush();
    }

    private function repair(Building $building): void
    {
        $this->bus->dispatch(new RepairBuildingCommand($this->colony->getId(), $building->getId()));
    }
}
