<?php

declare(strict_types=1);

namespace App\Tests\Building\Service;

use App\Building\Command\DemolishBuildingCommand;
use App\Building\Model\Building;
use App\Demo\Service\DemoSession;
use App\Tick\Service\TimeAdvanceService;
use App\Building\Command\BuildBuildingCommand;
use App\Building\Command\UpgradeBuildingCommand;
use App\Building\Exception\BuildQueueFullException;
use App\Building\Service\BuildBuildingCommandService;
use App\Building\Model\BuildOrder;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Faction\Service\FactionSeedService;
use App\Planet\Command\ClaimStartPlanetCommand;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Player\ValueObject\PlayerId;
use App\Resource\Model\Resource;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Tests\Integration\IntegrationTestCase;

final class BuildQueueTest extends IntegrationTestCase
{
    private CommandBusInterface $bus;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
    }

    public function test_one_build_runs_and_two_wait(): void
    {
        $planet = $this->bootstrapPlanet();

        $this->bus->dispatch(new BuildBuildingCommand($planet->getId(), BuildingType::IRON_MINE));
        $this->bus->dispatch(new BuildBuildingCommand($planet->getId(), BuildingType::HUB));
        $this->bus->dispatch(new BuildBuildingCommand($planet->getId(), BuildingType::DEPOT, StorageKind::BULK));

        $clock = self::getContainer()->get(AdjustableClock::class);
        self::assertSame(1, $planet->countActiveBuildJobs($clock->now()));
        self::assertSame(
            [BuildingType::HUB, BuildingType::DEPOT],
            array_map(static fn (BuildOrder $order): BuildingType => $order->getType(), $planet->getBuildOrders()),
        );
    }

    public function test_4th_build_throws_queue_full(): void
    {
        $planet = $this->bootstrapPlanet();

        $this->bus->dispatch(new BuildBuildingCommand($planet->getId(), BuildingType::IRON_MINE));
        $this->bus->dispatch(new BuildBuildingCommand($planet->getId(), BuildingType::HUB));
        $this->bus->dispatch(new BuildBuildingCommand($planet->getId(), BuildingType::DEPOT, StorageKind::BULK));

        $this->expectException(BuildQueueFullException::class);
        $this->bus->dispatch(new BuildBuildingCommand($planet->getId(), BuildingType::AGRI_DOME));
    }

    public function test_upgrade_counts_against_queue_slots(): void
    {
        $planet = $this->bootstrapPlanet();

        // 1× IRON_MINE bauen, dann fertig stellen
        $building = $this->bus->dispatch(new BuildBuildingCommand($planet->getId(), BuildingType::IRON_MINE));
        $clock = self::getContainer()->get(AdjustableClock::class);
        $clock->advanceSeconds(99999); // ready
        $this->em->refresh($building);
        // Einer läuft, einer wartet
        $this->bus->dispatch(new BuildBuildingCommand($planet->getId(), BuildingType::HUB));
        $this->bus->dispatch(new BuildBuildingCommand($planet->getId(), BuildingType::DEPOT, StorageKind::BULK));
        // Der Ausbau belegt den zweiten Warteplatz
        $this->bus->dispatch(new UpgradeBuildingCommand($planet->getId(), $building->getId()));

        // 4. Build sollte werfen
        $this->expectException(BuildQueueFullException::class);
        $this->bus->dispatch(new BuildBuildingCommand($planet->getId(), BuildingType::AGRI_DOME));
    }

    public function test_new_orders_line_up_behind_waiting_ones_even_when_nothing_runs(): void
    {
        $planet = $this->bootstrapPlanet();
        $this->bus->dispatch(new BuildBuildingCommand($planet->getId(), BuildingType::IRON_MINE));
        $this->bus->dispatch(new BuildBuildingCommand($planet->getId(), BuildingType::HUB));

        // Mine fertig, aber noch nicht gebucht
        $clock = self::getContainer()->get(AdjustableClock::class);
        $clock->advanceSeconds(20);
        $this->bus->dispatch(new BuildBuildingCommand($planet->getId(), BuildingType::AGRI_DOME));

        self::assertSame(0, $planet->countActiveBuildJobs($clock->now()));
        self::assertCount(2, $planet->getBuildOrders());
    }

    /** Ein Sprung und viele kurze ergeben denselben Stand, jeder Auftrag beginnt mit dem Ende des vorigen. */
    public function test_waiting_orders_start_exactly_when_the_previous_one_ends(): void
    {
        $time = self::getContainer()->get(TimeAdvanceService::class);
        $clock = self::getContainer()->get(AdjustableClock::class);
        $states = [];
        foreach ([[7200], array_fill(0, 72, 100)] as $steps) {
            $clock->reset(new \DateTimeImmutable('2030-01-01 12:00:00'));
            $this->em->getConnection()->executeStatement('DELETE FROM world_ticks');
            $planet = $this->bootstrapPlanet();
            $playerId = $planet->getPlayer()->getId();
            $ironBefore = $planet->getResourceAmount(ResourceType::IRON_ORE);
            $this->bus->dispatch(new BuildBuildingCommand($planet->getId(), BuildingType::HUB));
            $this->bus->dispatch(new BuildBuildingCommand($planet->getId(), BuildingType::DEPOT, StorageKind::BULK));
            $this->bus->dispatch(new BuildBuildingCommand($planet->getId(), BuildingType::IRON_MINE));
            self::assertLessThan($ironBefore, $planet->getResourceAmount(ResourceType::IRON_ORE));
            foreach ($steps as $seconds) {
                $time->advance($playerId, $seconds);
            }
            $this->em->clear();
            $planet = self::getContainer()->get(PlanetRepository::class)->find($planet->getId());
            self::assertSame([], $planet->getBuildOrders());
            $state = ['iron' => $planet->getResourceAmount(ResourceType::IRON_ORE), 'assigned' => $planet->getPopulation()->getAssigned()];
            foreach ($planet->getBuildings() as $building) {
                $state[] = $building->getType()->value . ' ' . $building->getLevel() . ' ' . $building->getFinishedAt()?->format('H:i:s');
            }
            // HUB und DEPOT je 30 s, Mine 10 s
            self::assertContains('hub 1 12:00:30', $state);
            self::assertContains('depot 1 12:01:00', $state);
            self::assertContains('iron_mine 1 12:01:10', $state);
            sort($state);
            $states[] = $state;
        }

        self::assertSame($states[0], $states[1]);
    }

    public function test_the_order_after_a_demolition_starts_when_it_ends(): void
    {
        $clock = self::getContainer()->get(AdjustableClock::class);
        $clock->reset(new \DateTimeImmutable('2030-01-01 12:00:00'));
        $planet = $this->bootstrapPlanet();
        $player = $planet->getPlayer();
        $hub = Building::createNewBuilding(BuildingType::HUB);
        $planet->addBuilding($hub, $clock->now());
        $this->em->flush();
        $time = self::getContainer()->get(TimeAdvanceService::class);
        $time->advance($player->getId(), 1);
        $planet = self::getContainer()->get(PlanetRepository::class)->find($planet->getId());
        $end = $this->bus->dispatch(new DemolishBuildingCommand($planet->getId(), $hub->getId()))->getDemolishAt();
        $order = $this->bus->dispatch(new BuildBuildingCommand($planet->getId(), BuildingType::IRON_MINE));

        // Eine Aktion dazwischen bucht den Abriss nicht vorweg, sonst ginge sein Ende verloren.
        $clock->advanceSeconds(60);
        $this->bus->dispatch(new BuildBuildingCommand($planet->getId(), BuildingType::AGRI_DOME));
        $time->advance($player->getId(), 1);

        $this->em->clear();
        self::assertNull($this->em->find(Building::class, $hub->getId()));
        self::assertEquals($end->modify('+10 seconds'), $this->em->find(Building::class, $order->getId())->getFinishedAt());
    }

    /** Ein blockierter Auftrag versucht es nur im Tick erneut, die dahinter warten mit. */
    public function test_an_order_without_workers_retries_only_in_the_tick(): void
    {
        $clock = self::getContainer()->get(AdjustableClock::class);
        $clock->reset(new \DateTimeImmutable('2030-01-01 12:00:00'));
        $planet = $this->bootstrapPlanet();
        $playerId = $planet->getPlayer()->getId();
        $time = self::getContainer()->get(TimeAdvanceService::class);
        $time->advance($playerId, 1);
        $planet = self::getContainer()->get(PlanetRepository::class)->find($planet->getId());
        $this->bus->dispatch(new BuildBuildingCommand($planet->getId(), BuildingType::HUB));
        $mine = $this->bus->dispatch(new BuildBuildingCommand($planet->getId(), BuildingType::IRON_MINE))->getId();
        $this->bus->dispatch(new BuildBuildingCommand($planet->getId(), BuildingType::DEPOT, StorageKind::BULK));
        $free = $planet->getPopulation()->getFree();
        $planet->getPopulation()->assign($free);
        $this->em->flush();

        $time->advance($playerId, 60);
        $planet = self::getContainer()->get(PlanetRepository::class)->find($planet->getId());
        self::assertCount(2, $planet->getBuildOrders());
        $planet->getPopulation()->release($free);
        $this->em->flush();

        $time->advance($playerId, 60);
        self::assertNull($this->em->find(Building::class, $mine));
        $time->advance($playerId, 780);
        self::assertEquals(new \DateTimeImmutable('2030-01-01 12:15:10'), $this->em->find(Building::class, $mine)->getFinishedAt());
    }

    /** Ein Spielstand von vor T-365: drei laufende Bauten, die Tabelle fehlt. */
    public function test_an_old_save_finishes_its_three_builds_and_a_new_order_waits(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $clock = self::getContainer()->get(AdjustableClock::class);
        $planet = $session->getOrCreatePlayer()->getPlanets()->first();
        $before = $planet->getBuildings()->count();
        for ($i = 0; $i < 3; ++$i) {
            $building = Building::createNewBuilding(BuildingType::HUB);
            $building->setFinishedAt($clock->now()->modify('+1 hour'));
            $planet->addBuilding($building, $clock->now());
        }
        $this->em->flush();
        $this->em->clear();
        $this->em->getConnection()->executeStatement('DROP TABLE build_queue');

        $player = $session->findPlayer();
        $planet = $player->getPlanets()->first();
        self::assertSame(3, $planet->countActiveBuildJobs($clock->now()));
        self::assertInstanceOf(BuildOrder::class, $this->bus->dispatch(new BuildBuildingCommand($planet->getId(), BuildingType::IRON_MINE)));

        self::getContainer()->get(TimeAdvanceService::class)->advance($player->getId(), 7200);
        $planet = $session->findPlayer()->getPlanets()->first();
        self::assertCount($before + 4, $planet->getBuildings());
        self::assertSame(0, $planet->countActiveBuildJobs($clock->now()));
    }

    private function bootstrapPlanet(): \App\Planet\Model\Planet
    {
        self::getContainer()->get(FactionSeedService::class)->seed();
        $playerId = PlayerId::generate();
        $planetId = PlanetId::generate();
        $this->bus->dispatch(new ClaimStartPlanetCommand($playerId, $planetId));
        $planet = self::getContainer()->get(PlanetRepository::class)->find($planetId);

        // Resources + Pop großzügig
        foreach ([
            ResourceType::IRON_ORE, ResourceType::COAL,
        ] as $r) {
            try {
                $planet->getResource($r)->setAmount(10000);
            } catch (\Throwable) {
                $planet->addResource(Resource::generateWithAmount($r, 10000));
            }
        }
        $planet->getPopulation()->grow(500);
        $this->em->flush();

        return $planet;
    }
}
