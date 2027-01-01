<?php

declare(strict_types=1);

namespace App\Tests\Governor\Service;

use App\Building\Command\BuildBuildingCommand;
use App\Building\Exception\BuildingLockedException;
use App\Building\Exception\ConstructionBusyException;
use App\Building\Model\Building;
use App\Building\Model\BuildOrder;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildJob;
use App\Building\Service\BuildingCostConfig;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Governor\Service\GovernorPlanner;
use App\Governor\ValueObject\GovernorBlocker;
use App\Governor\ValueObject\GovernorBlockerReason;
use App\Governor\ValueObject\GovernorNeed;
use App\Governor\ValueObject\GovernorPlan;
use App\Governor\ValueObject\GovernorTask;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetSize;
use App\Planet\ValueObject\PlanetType;
use App\Player\Model\Player;
use App\Research\Model\PlayerResearch;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Planet\BulkShares;
use App\Resource\ValueObject\StorageKind;
use App\Tests\Governor\GovernedColonies;
use App\Tests\Integration\IntegrationTestCase;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

/** T-348: Was ein Gouverneur als Nächstes baut und was ihn aufhält. */
final class GovernorPlannerTest extends IntegrationTestCase
{
    use GovernedColonies;

    /** Genug für alles, aber unter jeder Lagergrenze eines kargen Planeten. */
    private const PLENTY = ['water' => 2000, 'food' => 2000, 'oxygen' => 2000, 'iron_ore' => 600, 'coal' => 600];

    private AdjustableClock $clock;
    private Player $player;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->player = self::getContainer()->get(DemoSession::class)->reset();
    }

    // --- Strom ---------------------------------------------------------------

    public function test_a_colony_without_power_gets_a_hub_first(): void
    {
        $colony = $this->colony($this->player, stock: ['iron_ore' => 200, 'coal' => 60]);

        $this->assertNext(GovernorNeed::POWER, BuildingType::HUB, 1, $this->plan($colony));
    }

    /** Der erste Hub darf alles kosten, jeder weitere nur die Hälfte: Strom ist Überleben, Reserve ist es nicht. */
    public function test_only_the_first_hub_may_cost_the_whole_stock(): void
    {
        $colony = $this->colony($this->player, stock: ['iron_ore' => 50, 'coal' => 25]);
        $this->assertNext(GovernorNeed::POWER, BuildingType::HUB, 1, $this->plan($colony));

        $colony->getResource(ResourceType::COAL)->setAmount(24);
        $blocker = $this->plan($colony)->blockers[0];
        $this->assertBlocked(GovernorNeed::POWER, GovernorBlockerReason::SAVING, $blocker);
        self::assertSame([ResourceType::COAL, 25, 24], [$blocker->resource, $blocker->required, $blocker->limit]);

        $colony->getResource(ResourceType::COAL)->setAmount(49);
        $colony->getResource(ResourceType::IRON_ORE)->setAmount(400);
        $this->built($colony, BuildingType::HUB);
        $this->unmanned($colony, BuildingType::TELESCOPE, 8);
        $blocker = $this->plan($colony)->blockers[0];
        $this->assertBlocked(GovernorNeed::POWER, GovernorBlockerReason::SAVING, $blocker);
        self::assertSame([ResourceType::COAL, 50, 49], [$blocker->resource, $blocker->required, $blocker->limit]);
    }

    public function test_a_power_shortage_comes_before_everything_else(): void
    {
        $colony = $this->colony($this->player, stock: ['iron_ore' => 400, 'coal' => 100]);
        $this->built($colony, BuildingType::HUB);
        $this->unmanned($colony, BuildingType::TELESCOPE, 8);

        $this->assertNext(GovernorNeed::POWER, BuildingType::HUB, 1, $this->plan($colony));
    }

    public function test_without_a_free_slot_he_upgrades_the_lowest_hub(): void
    {
        $colony = $this->colony($this->player, size: PlanetSize::TINY, stock: ['iron_ore' => 400, 'coal' => 100]);
        $this->built($colony, BuildingType::HUB, 2);
        $lowest = $this->built($colony, BuildingType::HUB);
        $this->unmanned($colony, BuildingType::TELESCOPE, 18);
        $this->fillSlots($colony);

        $plan = $this->plan($colony);

        $this->assertNext(GovernorNeed::POWER, BuildingType::HUB, 2, $plan);
        self::assertSame($lowest, $plan->project->building);
    }

    // --- Versorger -----------------------------------------------------------

    public function test_the_supply_that_runs_out_first_gets_its_building(): void
    {
        $colony = $this->colony($this->player, stock: ['iron_ore' => 200, 'water' => 300, 'food' => 100]);
        $this->built($colony, BuildingType::HUB);

        $this->assertNext(GovernorNeed::SUPPLY, BuildingType::AGRI_DOME, 1, $this->plan($colony));

        $colony->getResource(ResourceType::WATER)->setAmount(50);
        $this->assertNext(GovernorNeed::SUPPLY, BuildingType::WATER_RECLAIMER, 1, $this->plan($colony));
    }

    public function test_oxygen_counts_only_without_breathable_air(): void
    {
        $terran = $this->colony($this->player, PlanetType::TERRAN, stock: [...self::PLENTY, 'oxygen' => 0]);
        $barren = $this->colony($this->player, PlanetType::BARREN, stock: [...self::PLENTY, 'oxygen' => 0]);
        $this->built($terran, BuildingType::HUB);
        $this->built($barren, BuildingType::HUB);

        self::assertNotSame(GovernorNeed::SUPPLY, $this->plan($terran)->need);
        $this->assertNext(GovernorNeed::SUPPLY, BuildingType::ATMOSPHERIC_PROCESSOR, 1, $this->plan($barren));
    }

    public function test_with_few_slots_left_he_upgrades_and_falls_back_to_the_last_slot(): void
    {
        $colony = $this->colony($this->player, size: PlanetSize::TINY, stock: ['iron_ore' => 300, 'water' => 0, 'food' => 2000]);
        $this->built($colony, BuildingType::HUB);
        $this->built($colony, BuildingType::WATER_RECLAIMER);
        $this->fillSlots($colony, leave: 1);
        $colony->getPopulation()->grow(80);

        $this->assertNext(GovernorNeed::SUPPLY, BuildingType::WATER_RECLAIMER, 2, $this->plan($colony));

        // Der Ausbau kostet 150, der Neubau 100.
        $colony->getResource(ResourceType::IRON_ORE)->setAmount(299);
        $this->assertNext(GovernorNeed::SUPPLY, BuildingType::WATER_RECLAIMER, 1, $this->plan($colony));
    }

    public function test_a_building_the_player_already_builds_is_not_ordered_twice(): void
    {
        $colony = $this->colony($this->player, stock: ['iron_ore' => 600, 'water' => 50, 'food' => 2000]);
        $this->built($colony, BuildingType::HUB);
        self::getContainer()->get(CommandBusInterface::class)->dispatch(new BuildBuildingCommand($colony->getId(), BuildingType::WATER_RECLAIMER));

        self::assertNotSame(GovernorNeed::SUPPLY, $this->plan($colony)->need);
    }

    // --- Wohnraum ------------------------------------------------------------

    public function test_a_full_colony_with_few_free_people_gets_a_hub(): void
    {
        $colony = $this->crowded(suppliers: 3);

        $this->assertNext(GovernorNeed::HOUSING, BuildingType::HUB, 1, $this->plan($colony));
    }

    public function test_more_people_only_once_the_suppliers_carry_them(): void
    {
        $colony = $this->crowded(suppliers: 2);

        $this->assertNext(GovernorNeed::HOUSING, BuildingType::WATER_RECLAIMER, 1, $this->plan($colony));
    }

    public function test_enough_free_people_need_no_housing(): void
    {
        $colony = $this->crowded(suppliers: 3);
        $colony->getPopulation()->release(20);

        self::assertNotSame(GovernorNeed::HOUSING, $this->plan($colony)->need);
    }

    // --- Lager ---------------------------------------------------------------

    public function test_a_full_store_of_a_mined_ore_gets_a_depot_of_its_kind(): void
    {
        $colony = $this->mining(ironStock: 9999);

        $plan = $this->plan($colony);

        $this->assertNext(GovernorNeed::STORAGE, BuildingType::DEPOT, 1, $plan);
        self::assertSame(StorageKind::BULK, $plan->project->storageKind);
    }

    public function test_a_limit_the_player_set_is_no_reason_for_a_depot(): void
    {
        $colony = $this->mining(ironStock: 600);
        BulkShares::set($colony, [ResourceType::IRON_ORE->value => 5]);

        self::assertNotSame(GovernorNeed::STORAGE, $this->plan($colony)->need);
    }

    /** @return iterable<string, array{int, bool}> Anteil Eisenerz, Depot */
    public static function sharesOfAFullStore(): iterable
    {
        yield '0 % ist Absicht' => [0, false];
        yield 'verteilt, aber fast voll' => [5, true];
    }

    /** T-357 */
    #[DataProvider('sharesOfAFullStore')]
    public function test_a_full_split_store_gets_a_depot_unless_the_share_is_0(int $percent, bool $depot): void
    {
        $colony = $this->mining(ironStock: 9999);
        BulkShares::set($colony, [ResourceType::IRON_ORE->value => $percent]);

        self::assertSame($depot, $this->plan($colony)->need === GovernorNeed::STORAGE);
    }

    public function test_he_stops_at_three_depot_levels(): void
    {
        $colony = $this->mining(ironStock: 9999);
        $this->built($colony, BuildingType::DEPOT, 3);

        self::assertNotSame(GovernorNeed::STORAGE, $this->plan($colony)->need);
    }

    // --- Förderung -----------------------------------------------------------

    public function test_iron_gets_the_first_mine_then_mines_grow_until_half_full(): void
    {
        $colony = $this->colony($this->player, PlanetType::VOLCANIC, stock: self::PLENTY);
        $this->built($colony, BuildingType::HUB);
        $this->assertNext(GovernorNeed::MINING, BuildingType::IRON_MINE, 1, $this->plan($colony));

        $this->research('advanced_mining');
        $mine = $this->built($colony, BuildingType::IRON_MINE);
        $this->assertNext(GovernorNeed::MINING, BuildingType::URANIUM_MINE, 1, $this->plan($colony));

        $this->built($colony, BuildingType::URANIUM_MINE);
        $this->built($colony, BuildingType::TRITIUM_MINE);
        $colony->ensureResource(ResourceType::URANIUM_ORE)->setAmount(400);
        $colony->ensureResource(ResourceType::TRITIUM_ORE)->setAmount(500);
        // T-357: Eisenerz hat 55 % von gut 5.000 m³, halb voll sind rund 700.
        $colony->getResource(ResourceType::IRON_ORE)->setAmount(900);
        self::assertNull($this->plan($colony)->project);

        $colony->getResource(ResourceType::IRON_ORE)->setAmount(300);
        $plan = $this->plan($colony);
        $this->assertNext(GovernorNeed::MINING, BuildingType::IRON_MINE, 2, $plan);
        self::assertSame($mine, $plan->project->building);
    }

    public function test_an_exhausted_deposit_gets_no_mine(): void
    {
        $colony = $this->colony($this->player, PlanetType::VOLCANIC, stock: self::PLENTY);
        $this->built($colony, BuildingType::HUB);
        $colony->getResourceDeposit(ResourceType::IRON_ORE)->setAmount(1000);

        self::assertNotSame(BuildingType::IRON_MINE, $this->plan($colony)->project?->type);
    }

    public function test_an_industrial_world_gets_no_mines(): void
    {
        $colony = $this->colony($this->player, PlanetType::VOLCANIC, people: 100, stock: self::PLENTY);
        $this->built($colony, BuildingType::HUB);
        $this->unmanned($colony, BuildingType::INDUSTRIAL_COMPLEX);

        $plan = $this->plan($colony);

        self::assertNull($plan->project);
        self::assertSame([], $plan->blockers);
    }

    // --- Ausgaben ------------------------------------------------------------

    public function test_he_spends_at_most_half_of_a_stock(): void
    {
        $colony = $this->colony($this->player, stock: ['iron_ore' => 199, 'water' => 0, 'food' => 2000]);
        $this->built($colony, BuildingType::HUB);
        // Stufe 2: Der Ausbau (113) ist auch zu teuer und bestimmt, worauf er spart (226).
        $this->built($colony, BuildingType::IRON_MINE, 2);

        $plan = $this->plan($colony);

        self::assertNull($plan->project);
        $this->assertBlocked(GovernorNeed::SUPPLY, GovernorBlockerReason::SAVING, $plan->blockers[0]);
        self::assertSame([ResourceType::IRON_ORE, 200, 199], [$plan->blockers[0]->resource, $plan->blockers[0]->required, $plan->blockers[0]->limit]);
        self::assertSame(226, $plan->missing['iron_ore']);
        $colony->getResource(ResourceType::IRON_ORE)->setAmount(200);
        $this->assertNext(GovernorNeed::SUPPLY, BuildingType::WATER_RECLAIMER, 1, $this->plan($colony));
    }

    public function test_he_saves_for_the_supplier_instead_of_a_cheaper_mine(): void
    {
        $colony = $this->colony($this->player, PlanetType::ICE, stock: ['iron_ore' => 190, 'coal' => 500, 'water' => 0, 'food' => 2000, 'oxygen' => 2000]);
        $this->research('advanced_mining');
        $this->built($colony, BuildingType::HUB);

        $plan = $this->plan($colony);

        self::assertNull($plan->project);
        self::assertContains(GovernorBlockerReason::RESERVED, array_column($plan->blockers, 'reason'));
    }

    public function test_the_mine_for_the_missing_ore_itself_goes_ahead(): void
    {
        $colony = $this->colony($this->player, stock: ['iron_ore' => 150, 'water' => 0, 'food' => 2000]);
        $this->built($colony, BuildingType::HUB);

        $plan = $this->plan($colony);

        $this->assertNext(GovernorNeed::MINING, BuildingType::IRON_MINE, 1, $plan);
        $this->assertBlocked(GovernorNeed::SUPPLY, GovernorBlockerReason::SAVING, $plan->blockers[0]);
    }

    /** Auf Welten ohne Eisen ist die Mitgift alles, was es je gibt. */
    public function test_without_iron_income_the_iron_stays_for_future_suppliers(): void
    {
        $this->research('advanced_mining');
        $colony = $this->colony($this->player, PlanetType::DESERT, stock: self::PLENTY);
        $this->built($colony, BuildingType::HUB);

        $plan = $this->plan($colony);

        self::assertNull($plan->project);
        self::assertSame([GovernorBlockerReason::RESERVED], array_values(array_unique(array_column($plan->blockers, 'reason'), SORT_REGULAR)));
    }

    public function test_a_cost_the_store_can_never_hold_twice_is_named(): void
    {
        $colony = $this->colony($this->player, size: PlanetSize::TINY, stock: ['iron_ore' => 700, 'food' => 2000, 'water' => 0]);
        $this->built($colony, BuildingType::HUB);
        $this->built($colony, BuildingType::IRON_MINE);
        $this->built($colony, BuildingType::WATER_RECLAIMER, 5);
        $this->fillSlots($colony);
        $colony->getPopulation()->grow(80);
        $colony->getBuildings()->first()->startDemolition(new DateTimeImmutable('2030-01-01 12:00:00'));

        $blockers = array_filter($this->plan($colony)->blockers, static fn (GovernorBlocker $blocker): bool => $blocker->need === GovernorNeed::SUPPLY);

        self::assertSame([GovernorBlockerReason::STORAGE_TOO_SMALL], array_values(array_column($blockers, 'reason')));
    }

    public function test_locked_and_refused_projects_name_the_reason_of_the_game_action(): void
    {
        $colony = $this->colony($this->player, stock: self::PLENTY);
        $this->built($colony, BuildingType::HUB);
        $this->built($colony, BuildingType::IRON_MINE);

        $plan = $this->plan($colony);

        self::assertInstanceOf(BuildingLockedException::class, $plan->blockers[0]->cause);
        $colony->getResource(ResourceType::WATER)->setAmount(0);
        for ($i = 0; $i < 3; ++$i) {
            $this->unmanned($colony, BuildingType::TEMPLE)->setFinishedAt(new DateTimeImmutable('2030-02-01'));
        }
        self::assertInstanceOf(ConstructionBusyException::class, $this->plan($colony)->blockers[0]->cause);
    }

    /** T-365: Wartet ein Auftrag, beginnt er auch bei freiem Bau nichts. */
    public function test_a_waiting_order_blocks_the_governor_although_nothing_is_running(): void
    {
        $colony = $this->colony($this->player, stock: ['iron_ore' => 200, 'coal' => 60]);
        $this->assertNext(GovernorNeed::POWER, BuildingType::HUB, 1, $this->plan($colony));

        $colony->addBuildOrder(new BuildOrder(BuildingId::generate(), $colony, BuildJob::BUILD, BuildingType::IRON_MINE, 1, $this->clock->now()));
        $plan = $this->plan($colony);

        self::assertSame(0, $colony->countActiveBuildJobs($this->clock->now()));
        self::assertNull($plan->project);
        self::assertInstanceOf(ConstructionBusyException::class, $plan->blockers[0]->cause);
    }

    public function test_mines_leave_people_for_the_next_supplier(): void
    {
        $colony = $this->colony($this->player, PlanetType::VOLCANIC, people: 24, stock: self::PLENTY);
        $this->built($colony, BuildingType::HUB);

        $plan = $this->plan($colony);

        self::assertNull($plan->project);
        $this->assertBlocked(GovernorNeed::MINING, GovernorBlockerReason::NO_WORKERS, $plan->blockers[0]);
        $colony->getPopulation()->grow(1);
        $this->assertNext(GovernorNeed::MINING, BuildingType::IRON_MINE, 1, $this->plan($colony));
    }

    public function test_an_empty_planet_needs_nothing(): void
    {
        $plan = $this->plan($this->colony($this->player, people: 0, stock: self::PLENTY));

        self::assertNull($plan->project);
        self::assertSame([], $plan->blockers);
    }

    /** @return iterable<string, array{PlanetType}> */
    public static function types(): iterable
    {
        foreach (PlanetType::cases() as $type) {
            yield $type->value => [$type];
        }
    }

    /** Was er vorschlägt, nimmt die Spielaktion auch an, und nichts wird teurer als erlaubt. */
    #[DataProvider('types')]
    public function test_every_plan_is_affordable_within_the_limit(PlanetType $type): void
    {
        $this->research('basic_mining');
        $this->research('advanced_mining');
        $colony = $this->colony($this->player, $type, stock: ['iron_ore' => 600, 'coal' => 200]);
        $this->built($colony, BuildingType::HUB);
        $costs = new BuildingCostConfig();
        for ($i = 0; $i < 6 && ($project = $this->plan($colony)->project) !== null; ++$i) {
            foreach ($costs->getCost($project->type, $project->level() - 1)->iterateResources() as [$resource, $amount]) {
                self::assertLessThanOrEqual($colony->getResourceAmount($resource) / 2, $amount);
            }
            self::getContainer()->get(CommandBusInterface::class)->dispatch(new BuildBuildingCommand($colony->getId(), $project->type, $project->storageKind));
            $this->clock->advanceSeconds(900);
        }
        self::assertGreaterThan(1, $i);
    }

    // --- Aufgabe (T-349) -----------------------------------------------------

    public function test_a_task_builds_the_mine_on_a_deposit_and_grows_it_until_it_is_enough(): void
    {
        $colony = $this->suppliedWorld();
        $this->assertNext(GovernorNeed::TASK, BuildingType::IRON_MINE, 1, $this->planTask($colony, ResourceType::IRON_ORE, 300));

        $mine = $this->built($colony, BuildingType::IRON_MINE);
        self::assertNotSame(GovernorNeed::TASK, $this->planTask($colony, ResourceType::IRON_ORE, 40)->need, 'reicht für 40 am Tag');

        // Ohne freien Bauplatz baut er die vorhandene Mine aus.
        $this->fillSlots($colony);
        $plan = $this->planTask($colony, ResourceType::IRON_ORE, 5000);
        $this->assertNext(GovernorNeed::TASK, BuildingType::IRON_MINE, 2, $plan);
        self::assertSame($mine, $plan->project->building);
    }

    public function test_a_task_builds_a_refinery_and_the_mines_for_it(): void
    {
        $this->research('basic_mining');
        $this->research('metallurgy');
        $colony = $this->suppliedWorld();
        $seen = [];
        while (($plan = $this->planTask($colony, ResourceType::IRON_BAR, 20))->need === GovernorNeed::TASK) {
            $seen[] = $plan->project->type;
            $this->built($colony, $plan->project->type);
            self::assertLessThan(8, count($seen));
        }

        self::assertContains(BuildingType::IRON_SMELTER, $seen);
        self::assertContains(BuildingType::IRON_MINE, $seen);
        self::assertContains(BuildingType::COAL_MINE, $seen);
        self::assertSame([], $plan->taskBlockers);
    }

    /** Vor Wohnraum, Lager und Förderung, aber nie vor dem Überleben der eigenen Kolonie. */
    public function test_a_task_comes_after_survival(): void
    {
        $colony = $this->suppliedWorld();
        $colony->getResource(ResourceType::WATER)->setAmount(50);
        $this->assertNext(GovernorNeed::SUPPLY, BuildingType::WATER_RECLAIMER, 1, $this->planTask($colony, ResourceType::IRON_ORE, 300));

        $dark = $this->colony($this->player, stock: self::PLENTY);
        $this->assertNext(GovernorNeed::POWER, BuildingType::HUB, 1, $this->planTask($dark, ResourceType::IRON_ORE, 300));
    }

    public function test_a_task_may_spend_what_care_must_leave(): void
    {
        $colony = $this->suppliedWorld();
        $cost = (new BuildingCostConfig())->getCost(BuildingType::IRON_MINE)->resources[ResourceType::IRON_ORE->value];
        $colony->getResource(ResourceType::IRON_ORE)->setAmount($cost);

        self::assertNull($this->plan($colony)->project);
        $this->assertNext(GovernorNeed::TASK, BuildingType::IRON_MINE, 1, $this->planTask($colony, ResourceType::IRON_ORE, 300));
    }

    public function test_without_deposit_or_input_he_names_it_and_still_cares_for_the_colony(): void
    {
        $this->research('metallurgy');
        $colony = $this->colony($this->player, PlanetType::VOLCANIC, stock: [...self::PLENTY, 'coal' => 0]);
        $this->built($colony, BuildingType::HUB);
        foreach ([[ResourceType::COAL, GovernorBlockerReason::NO_DEPOSIT], [ResourceType::IRON_BAR, GovernorBlockerReason::MISSING_INPUT]] as [$resource, $reason]) {
            $plan = $this->planTask($colony, $resource, 100);
            self::assertContains($reason, array_map(static fn (GovernorBlocker $blocker): GovernorBlockerReason => $blocker->reason, $plan->taskBlockers));
            self::assertNotNull($plan->project);
        }
    }

    private function suppliedWorld(): Planet
    {
        $colony = $this->colony($this->player, stock: self::PLENTY);
        $this->built($colony, BuildingType::HUB);

        return $colony;
    }

    private function planTask(Planet $planet, ResourceType $resource, int $perDay): GovernorPlan
    {
        $task = new GovernorTask('aufgabe', $resource, (string) $this->player->getPlanets()->first()->getId(), $perDay);

        return self::getContainer()->get(GovernorPlanner::class)->plan($planet, $this->clock->now(), $task);
    }

    private function plan(Planet $colony): GovernorPlan
    {
        return self::getContainer()->get(GovernorPlanner::class)->plan($colony, $this->clock->now());
    }

    private function assertNext(GovernorNeed $need, BuildingType $type, int $level, GovernorPlan $plan): void
    {
        self::assertSame([$need, $type, $level], [$plan->need, $plan->project?->type, $plan->project?->level()]);
        self::assertSame($level > 1, $plan->project->building !== null);
    }

    private function assertBlocked(GovernorNeed $need, GovernorBlockerReason $reason, GovernorBlocker $blocker): void
    {
        self::assertSame([$need, $reason], [$blocker->need, $blocker->reason]);
    }

    /** Volle Kolonie, in der bis auf 25 alle arbeiten. */
    private function crowded(int $suppliers): Planet
    {
        $colony = $this->colony($this->player, stock: self::PLENTY);
        $this->built($colony, BuildingType::HUB);
        $colony->getPopulation()->grow(100);
        $this->built($colony, BuildingType::WATER_RECLAIMER, $suppliers);
        $this->built($colony, BuildingType::AGRI_DOME, $suppliers);
        $colony->getPopulation()->assign($colony->getPopulation()->getFree() - 25);

        return $colony;
    }

    private function mining(int $ironStock): Planet
    {
        $colony = $this->colony($this->player, stock: [...self::PLENTY, 'iron_ore' => $ironStock]);
        $this->built($colony, BuildingType::HUB);
        $this->built($colony, BuildingType::IRON_MINE);

        return $colony;
    }

    private function unmanned(Planet $planet, BuildingType $type, int $level = 1): Building
    {
        $building = Building::createNewBuilding($type);
        $building->setLevel($level);
        $planet->addBuilding($building, $this->clock->now());

        return $building;
    }

    private function fillSlots(Planet $planet, int $leave = 0): void
    {
        while ($planet->getBuildingSlotsUsed() < $planet->getEffectiveBuildingSlotCap() - $leave) {
            $this->unmanned($planet, BuildingType::AA_BATTERY)->setLevel(0);
        }
    }

    private function research(string $slug): void
    {
        $this->em->persist(PlayerResearch::generate($this->player, $slug));
        $this->em->flush();
    }
}
