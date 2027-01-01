<?php

declare(strict_types=1);

namespace App\Tests\Building\Service;

use App\Building\Command\BuildBuildingCommand;
use App\Building\Command\CancelBuildCommand;
use App\Building\Command\DemolishBuildingCommand;
use App\Building\Command\RemoveBuildOrderCommand;
use App\Building\Command\UpgradeBuildingCommand;
use App\Building\Exception\BuildingAlreadyExistsException;
use App\Building\Exception\BuildQueueFullException;
use App\Building\Exception\PlanetSlotsFullException;
use App\Building\Model\Building;
use App\Building\Model\BuildOrder;
use App\Building\Service\BuildBuildingCommandService;
use App\Building\Service\BuildingCostConfig;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Faction\Service\FactionSeedService;
use App\Planet\Command\ClaimStartPlanetCommand;
use App\Planet\Command\SetBulkSharesCommand;
use App\Planet\Command\SetStorageLimitCommand;
use App\Planet\Model\Planet;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetSize;
use App\Planet\ValueObject\PlanetType;
use App\Player\ValueObject\PlayerId;
use App\Research\Command\StartResearchCommand;
use App\Research\Model\PlayerResearch;
use App\Research\Repository\PlayerResearchRepository;
use App\Research\Service\ResearchTree;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Tests\Building\TwoCrews;
use App\Tests\Integration\IntegrationTestCase;
use App\Tick\Service\TimeAdvanceService;
use DateTimeImmutable;

/** T-365: Abnahmekriterien der Bauschlange. */
final class BuildQueueAcceptanceTest extends IntegrationTestCase
{
    private CommandBusInterface $bus;
    private AdjustableClock $clock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
    }

    /** AC1 */
    public function test_a_second_planet_has_its_own_queue(): void
    {
        $home = $this->startPlanet();
        $colony = new Planet(PlanetId::generate(), null, PlanetType::TERRAN, PlanetSize::MEDIUM);
        $home->getSolarSystem()->addPlanet($colony);
        $home->getPlayer()->claimPlanet($colony);
        $colony->ensureResource(ResourceType::IRON_ORE)->setAmount(1000);
        $colony->ensureResource(ResourceType::COAL)->setAmount(500);
        $colony->getPopulation()->grow(100);
        $this->em->persist($colony);
        $this->em->flush();
        for ($i = 0; $i < 3; ++$i) {
            $this->build($home, BuildingType::IRON_MINE);
        }

        self::assertInstanceOf(Building::class, $this->build($colony, BuildingType::HUB));
        self::assertInstanceOf(BuildOrder::class, $this->build($colony, BuildingType::IRON_MINE));
        self::assertInstanceOf(BuildOrder::class, $this->build($colony, BuildingType::IRON_MINE));
        self::assertCount(2, $home->getBuildOrders());
        self::assertCount(2, $colony->getBuildOrders());
        $this->expectException(BuildQueueFullException::class);
        $this->build($colony, BuildingType::IRON_MINE);
    }

    /** AC3 */
    public function test_resources_are_paid_when_queued_and_not_again_at_the_start(): void
    {
        $planet = $this->startPlanet();
        $costs = self::getContainer()->get(BuildingCostConfig::class);
        $this->build($planet, BuildingType::IRON_MINE);
        $before = $planet->getResourceAmount(ResourceType::IRON_ORE);
        $this->build($planet, BuildingType::HUB);
        $afterQueueing = $before - $costs->getCost(BuildingType::HUB)->resources[ResourceType::IRON_ORE->value];
        self::assertSame($afterQueueing, $planet->getResourceAmount(ResourceType::IRON_ORE));

        // Die Mine (10 s) ist fertig, der Hub beginnt; noch kein Tick, also keine Förderung
        self::getContainer()->get(TimeAdvanceService::class)->advance($planet->getPlayer()->getId(), 15);

        $planet = $this->reload($planet);
        self::assertSame([], $planet->getBuildOrders());
        self::assertSame($afterQueueing, $planet->getResourceAmount(ResourceType::IRON_ORE));
    }

    /** AC5 */
    public function test_removing_a_waiting_upgrade_refunds_it_and_the_later_levels_in_full(): void
    {
        $planet = $this->startPlanet();
        $this->research($planet, 'build_planning', 1);
        $id = $this->build($planet, BuildingType::WATER_RECLAIMER)->getId();
        $start = $this->stock($planet);
        $first = $this->upgrade($planet, $id);
        $afterFirst = $this->stock($planet);
        $hub = $this->build($planet, BuildingType::HUB);
        $afterHub = $this->stock($planet);
        $this->upgrade($planet, $id);
        self::assertNotSame($afterHub, $this->stock($planet));

        $this->bus->dispatch(new RemoveBuildOrderCommand($planet->getId(), $first->getId()));

        self::assertSame([(string) $hub->getId()], array_map(
            static fn (BuildOrder $order): string => (string) $order->getId(),
            $planet->getBuildOrders(),
        ));
        // Beide Ausbauten voll zurück, der Hub bleibt bezahlt
        $hubCost = [$start[0] - ($afterFirst[0] - $afterHub[0]), $start[1] - ($afterFirst[1] - $afterHub[1])];
        self::assertSame($hubCost, $this->stock($planet));
    }

    /** AC5 */
    public function test_cancelling_the_running_upgrade_refunds_half_and_the_waiting_upgrade_in_full(): void
    {
        $planet = $this->startPlanet();
        $id = $this->build($planet, BuildingType::WATER_RECLAIMER)->getId();
        $this->clock->advanceSeconds(86_400);
        $start = $this->stock($planet);
        $this->upgrade($planet, $id);
        $running = $this->stock($planet);
        $this->upgrade($planet, $id);
        $waiting = $this->stock($planet);
        $this->build($planet, BuildingType::HUB);
        $queued = $this->stock($planet);

        $this->bus->dispatch(new CancelBuildCommand($planet->getId(), $id));

        $expected = [];
        foreach ([0, 1] as $i) {
            $expected[$i] = $queued[$i] + intdiv($start[$i] - $running[$i], 2) + ($running[$i] - $waiting[$i]);
        }
        self::assertGreaterThan($queued[0], $expected[0]);
        self::assertSame($expected, $this->stock($planet));
        // Der Bau ist frei: Der Hub beginnt sofort, ohne Zeitsprung
        self::assertSame([], $planet->getBuildOrders());
        self::assertSame(1, $planet->countActiveBuildJobs($this->clock->now()));
    }

    /** AC4, AC5: Nimmt man den blockierten ersten Auftrag heraus, beginnt der nächste sofort. */
    public function test_removing_the_blocked_head_starts_the_next_order_at_once(): void
    {
        $planet = $this->startPlanet();
        $time = self::getContainer()->get(TimeAdvanceService::class);
        $time->advance($planet->getPlayer()->getId(), 1);
        $planet = $this->reload($planet);
        $depot = $this->ready($planet, BuildingType::DEPOT, StorageKind::BULK);
        $this->build($planet, BuildingType::HUB);
        $head = $this->build($planet, BuildingType::IRON_MINE);
        $this->bus->dispatch(new DemolishBuildingCommand($planet->getId(), $depot->getId()));
        $planet->getPopulation()->assign($planet->getPopulation()->getFree());
        $this->em->flush();
        $time->advance($planet->getPlayer()->getId(), 60);
        $planet = $this->reload($planet);
        self::assertCount(2, $planet->getBuildOrders());

        $this->bus->dispatch(new RemoveBuildOrderCommand($planet->getId(), $head->getId()));

        self::assertSame([], $planet->getBuildOrders());
        self::assertTrue($this->em->find(Building::class, $depot->getId())->isBeingDemolished());
    }

    /** AC6 */
    public function test_demolition_shares_the_crew_and_the_places_with_building(): void
    {
        $planet = $this->startPlanet();
        $depot = $this->ready($planet, BuildingType::DEPOT, StorageKind::BULK);
        $this->build($planet, BuildingType::IRON_MINE);

        $order = $this->bus->dispatch(new DemolishBuildingCommand($planet->getId(), $depot->getId()));
        self::assertInstanceOf(BuildOrder::class, $order);
        self::assertFalse($depot->isBeingDemolished());
        $this->build($planet, BuildingType::HUB);

        $this->expectException(BuildQueueFullException::class);
        $this->build($planet, BuildingType::IRON_MINE);
    }

    /** AC6 */
    public function test_a_running_demolition_makes_new_builds_wait(): void
    {
        $planet = $this->startPlanet();
        $depot = $this->ready($planet, BuildingType::DEPOT, StorageKind::BULK);
        $this->bus->dispatch(new DemolishBuildingCommand($planet->getId(), $depot->getId()));

        self::assertInstanceOf(BuildOrder::class, $this->build($planet, BuildingType::IRON_MINE));
    }

    /** AC6 */
    public function test_a_queued_new_building_occupies_its_slots_and_counts_as_unique(): void
    {
        $planet = $this->startPlanet();
        while ($planet->getEffectiveBuildingSlotCap() - $planet->getBuildingSlotsUsed() > 4) {
            $this->ready($planet, BuildingType::IRON_MINE);
        }
        $this->build($planet, BuildingType::IRON_MINE);
        self::assertInstanceOf(BuildOrder::class, $this->build($planet, BuildingType::RESEARCH_LAB));

        try {
            $this->build($planet, BuildingType::RESEARCH_LAB);
            self::fail('A queued lab counts as existing.');
        } catch (BuildingAlreadyExistsException) {
        }
        $this->expectException(PlanetSlotsFullException::class);
        $this->build($planet, BuildingType::IRON_MINE);
    }

    /** AC8, AC2 */
    public function test_with_parallel_construction_two_run_four_wait_and_the_seventh_is_refused(): void
    {
        $planet = $this->startPlanet();
        TwoCrews::give($this->em, $planet->getPlayer());
        $results = [
            $this->build($planet, BuildingType::HUB),
            $this->build($planet, BuildingType::DEPOT, StorageKind::BULK),
        ];
        for ($i = 0; $i < 4; ++$i) {
            $results[] = $this->build($planet, BuildingType::IRON_MINE);
        }
        self::assertSame(
            [Building::class, Building::class, BuildOrder::class, BuildOrder::class, BuildOrder::class, BuildOrder::class],
            array_map(get_class(...), $results),
        );
        self::assertSame(2, $planet->countActiveBuildJobs($this->clock->now()));
        try {
            $this->build($planet, BuildingType::IRON_MINE);
            self::fail('The 7th order must be refused.');
        } catch (BuildQueueFullException $e) {
            self::assertSame([4, 4], [$e->waiting, $e->places]);
        }

        self::getContainer()->get(TimeAdvanceService::class)->advance($planet->getPlayer()->getId(), 600);

        // HUB und Depot enden nach 30 s, dann je 2 Minen (10 s) gleichzeitig
        $ends = array_map(
            fn (object $order): string => $this->em->find(Building::class, $order->getId())->getFinishedAt()->format('H:i:s'),
            array_slice($results, 2),
        );
        self::assertSame(['12:00:40', '12:00:40', '12:00:50', '12:00:50'], $ends);
    }

    /** AC9 */
    public function test_parallel_construction_fits_into_the_storage_of_an_expanded_start_planet(): void
    {
        $planet = $this->startPlanet(generous: false);
        $cost = self::getContainer()->get(ResearchTree::class)->get('parallel_construction')->resourceCostBase;
        self::assertLessThan($cost[ResourceType::IRON_BAR->value], $planet->getStorageLimitQuantity(ResourceType::IRON_BAR));
        $playerId = $planet->getPlayer()->getId();
        $time = self::getContainer()->get(TimeAdvanceService::class);
        // Was man höchstens ansparen kann: alles bis zur eigenen Grenze
        $fill = function () use (&$planet): void {
            foreach (ResourceType::cases() as $type) {
                $planet->ensureResource($type)->setAmount($planet->getStorageLimitQuantity($type));
            }
            $this->em->flush();
        };
        $wait = function () use ($time, $playerId, &$planet): void {
            $time->advance($playerId, 3600);
            $planet = $this->reload($planet);
        };
        $this->bus->dispatch(new SetStorageLimitCommand($playerId, $planet->getId(), ResourceType::IRON_BAR, 100));

        // Mehr Anteil im Schüttgutlager für die Ausbaukosten des Lagerhauses
        $this->bus->dispatch(new SetBulkSharesCommand($playerId, $planet->getId(), ['iron_ore' => 50, 'coal' => 50]));
        $planet = $this->reload($planet);
        $fill();
        $this->build($planet, BuildingType::RESEARCH_LAB);
        $wait();
        $fill();
        $depot = $this->build($planet, BuildingType::DEPOT, StorageKind::WAREHOUSE)->getId();
        $wait();
        for ($level = 1; $planet->getStorageLimitQuantity(ResourceType::IRON_BAR) < $cost[ResourceType::IRON_BAR->value]; ++$level) {
            self::assertLessThan(10, $level, 'Warehouse does not get large enough.');
            $fill();
            $this->upgrade($planet, $depot, StorageKind::WAREHOUSE);
            $wait();
        }
        $this->bus->dispatch(new SetBulkSharesCommand($playerId, $planet->getId(), ['iron_ore' => 10, 'coal' => 10, 'silicon' => 80]));
        $planet = $this->reload($planet);
        $this->research($planet, 'build_planning', 3);
        $fill();

        $this->bus->dispatch(new StartResearchCommand($playerId, 'parallel_construction'));

        $time->advance($playerId, 2 * 86_400);
        self::assertSame(1, self::getContainer()->get(PlayerResearchRepository::class)
            ->findOneByPlayerAndSlug($this->reload($planet)->getPlayer(), 'parallel_construction')?->getLevel());
    }

    /** AC10 */
    public function test_hq_speeds_up_the_build_but_neither_hq_nor_logistics_change_the_number_of_builds(): void
    {
        $planet = $this->startPlanet();
        $service = self::getContainer()->get(BuildBuildingCommandService::class);
        $hq = array_values(array_filter(
            $planet->getBuildings()->toArray(),
            static fn (Building $building): bool => $building->getType() === BuildingType::HQ,
        ))[0];
        $durations = [];
        foreach ([4, 5, 10] as $level) {
            $hq->setLevel($level);
            $durations[$level] = $service->getDurationSeconds($planet, BuildingType::RESEARCH_LAB, $this->clock->now());
        }
        self::assertSame((int) round($durations[4] / 1.05), $durations[5]);
        self::assertSame((int) round($durations[4] / 1.10), $durations[10]);

        $hq->setLevel(15);
        $this->research($planet, 'logistics_1', 3);
        for ($i = 0; $i < 3; ++$i) {
            $this->build($planet, BuildingType::IRON_MINE);
        }
        self::assertSame(1, $planet->countActiveBuildJobs($this->clock->now()));

        $description = self::getContainer()->get(ResearchTree::class)->get('logistics_1')->description;
        self::assertStringNotContainsString('Bau', $description);

        $this->expectException(BuildQueueFullException::class);
        $this->build($planet, BuildingType::IRON_MINE);
    }

    private function build(Planet $planet, BuildingType $type, ?StorageKind $kind = null): Building|BuildOrder
    {
        return $this->bus->dispatch(new BuildBuildingCommand($planet->getId(), $type, $kind));
    }

    private function upgrade(Planet $planet, BuildingId $id, ?StorageKind $kind = null): Building|BuildOrder
    {
        return $this->bus->dispatch(new UpgradeBuildingCommand($planet->getId(), $id, $kind));
    }

    private function ready(Planet $planet, BuildingType $type, ?StorageKind $kind = null): Building
    {
        $building = Building::createNewBuilding($type, $kind);
        $building->setFinishedAt($this->clock->now()->modify('-1 hour'));
        $planet->addBuilding($building, $this->clock->now());
        $this->em->flush();

        return $building;
    }

    private function research(Planet $planet, string $slug, int $level): void
    {
        $this->em->persist(PlayerResearch::generate($planet->getPlayer(), $slug, $level));
        $this->em->flush();
    }

    /** @return array{int, int} */
    private function stock(Planet $planet): array
    {
        return [$planet->getResourceAmount(ResourceType::IRON_ORE), $planet->getResourceAmount(ResourceType::COAL)];
    }

    private function reload(Planet $planet): Planet
    {
        $this->em->clear();

        return self::getContainer()->get(PlanetRepository::class)->find($planet->getId());
    }

    private function startPlanet(bool $generous = true): Planet
    {
        self::getContainer()->get(FactionSeedService::class)->seed();
        $planetId = PlanetId::generate();
        $this->bus->dispatch(new ClaimStartPlanetCommand(PlayerId::generate(), $planetId));
        $planet = self::getContainer()->get(PlanetRepository::class)->find($planetId);
        if ($generous) {
            $planet->ensureResource(ResourceType::IRON_ORE)->setAmount(1000);
            $planet->ensureResource(ResourceType::COAL)->setAmount(400);
            $planet->getPopulation()->grow(200);
            $this->em->flush();
        }

        return $planet;
    }
}
