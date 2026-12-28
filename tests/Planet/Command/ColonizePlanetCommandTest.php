<?php

declare(strict_types=1);

namespace App\Tests\Planet\Command;

use App\Building\Command\BuildBuildingCommand;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Fleet\Service\FleetArrivalService;
use App\Planet\Exception\InsufficientColonyProvisionsException;
use App\Planet\ValueObject\PlanetSize;
use App\Planet\ValueObject\PlanetType;
use App\Tick\Service\TimeAdvanceService;
use App\Planet\Command\ColonizePlanetCommand;
use App\Planet\Exception\ColonyShipNotDockedException;
use App\Planet\Exception\NotAColonyShipException;
use App\Planet\Exception\PlanetAlreadyClaimedException;
use App\Planet\Exception\PlanetCapReachedException;
use App\Planet\Exception\PlanetNotFoundException;
use App\Player\ValueObject\PlayerBubbleStatus;
use App\Planet\Exception\ShipNotFoundException;
use App\Planet\Exception\ShipNotReadyException;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Planet\BulkShares;
use App\Resource\ValueObject\StorageKind;
use App\Ship\Model\Ship;
use App\Ship\Repository\ShipRepository;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\IntegrationTestCase;
use DateTimeImmutable;

final class ColonizePlanetCommandTest extends IntegrationTestCase
{
    private CommandBusInterface $bus;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
    }

    public function test_colonize_succeeds_consumes_ship_and_transfers_pop(): void
    {
        [$player, $home, $target, $ship] = $this->seed(
            popHomeTotal: 100,
            popHomeAssigned: 50,
            shipType: ShipType::COLONY_SHIP,
            shipReady: true,
        );

        $this->colonize($ship, $target);

        $this->em->clear();

        // Heimat: -50 assigned + -50 total (Pop verließ den Planeten)
        $reloadedHome = $this->em->find(Planet::class, $home->getId());
        self::assertSame(50, $reloadedHome->getPopulation()->getTotal());
        self::assertSame(0, $reloadedHome->getPopulation()->getAssigned());

        // Target: claimed + Start-Pop 50
        $reloadedTarget = $this->em->find(Planet::class, $target->getId());
        self::assertNotNull($reloadedTarget->getPlayer());
        self::assertSame($player->getId()->__toString(), $reloadedTarget->getPlayer()->getId()->__toString());
        self::assertSame(50, $reloadedTarget->getPopulation()->getTotal());

        // Ship: gelöscht
        $repo = self::getContainer()->get(ShipRepository::class);
        self::assertNull($repo->find($ship->getId()));
    }

    /** T-227: Regression, ohne Bestandszeilen brach der erste Tick ab. */
    public function test_colonize_then_one_tick_runs(): void
    {
        [$player, , $target, $ship] = $this->seed(
            popHomeTotal: 100,
            popHomeAssigned: 50,
            shipType: ShipType::COLONY_SHIP,
            shipReady: true,
        );
        $this->colonize($ship, $target);

        self::getContainer()->get(TimeAdvanceService::class)->advance($player->getId(), 900);
        $this->em->clear();

        self::assertGreaterThan(0, $this->em->find(Planet::class, $target->getId())->getPopulation()->getTotal());
    }

    /** T-318: the raised iron limit belongs to the home, a colony starts on the default. */
    public function test_colony_keeps_the_start_split(): void
    {
        [, $home, $target, $ship] = $this->seed(
            popHomeTotal: 100,
            popHomeAssigned: 50,
            shipType: ShipType::COLONY_SHIP,
            shipReady: true,
        );
        BulkShares::set($home, [ResourceType::IRON_ORE->value => 35]);
        $this->em->flush();

        $this->colonize($ship, $target);
        $this->em->clear();

        $colony = $this->em->find(Planet::class, $target->getId());
        self::assertNotNull($colony->getPlayer());
        self::assertFalse($colony->hasCustomStorageLimit(ResourceType::IRON_ORE));
        self::assertSame(Planet::generatePlanet(PlanetId::generate())->getBulkShares(), $colony->getBulkShares());
    }

    /** T-227: Ungünstigster Fall (wenig Bauplätze, höchster Verbrauch), nur mit dem Mitgebrachten. */
    public function test_colony_builds_supply_from_what_it_brought_and_is_inhabited_after_1000_ticks(): void
    {
        [$player, $home, $target, $ship] = $this->seed(
            popHomeTotal: 100,
            popHomeAssigned: 50,
            shipType: ShipType::COLONY_SHIP,
            shipReady: true,
            target: Planet::generatePlanet(PlanetId::generate(), PlanetType::DESERT, PlanetSize::TINY),
        );
        // T-320: der 2-Tage-Vorrat einer Wüste ist größer als das Grundlager.
        foreach ([ResourceType::WATER, ResourceType::FOOD] as $type) {
            $home->getResource($type)->setAmount(3075);
        }
        $home->ensureResource(ResourceType::OXYGEN)->setAmount(2000);
        $home->getResource(ResourceType::IRON_ORE)->setAmount(800);
        $this->em->flush();
        $this->colonize($ship, $target);

        foreach ([BuildingType::HUB, BuildingType::WATER_RECLAIMER, BuildingType::AGRI_DOME] as $type) {
            $this->bus->dispatch(new BuildBuildingCommand($target->getId(), $type));
        }
        $time = self::getContainer()->get(TimeAdvanceService::class);
        $time->advance($player->getId(), 7200);
        $this->bus->dispatch(new BuildBuildingCommand($target->getId(), BuildingType::ATMOSPHERIC_PROCESSOR));
        for ($i = 0; $i < 1000; $i++) {
            $time->advance($player->getId(), 900);
            if (self::getContainer()->has('doctrine.debug_data_holder')) {
                self::getContainer()->get('doctrine.debug_data_holder')->reset();
            }
        }
        $this->em->clear();

        $colony = $this->em->find(Planet::class, $target->getId());
        self::assertCount(4, $colony->getBuildings());
        self::assertGreaterThan(0, $colony->getPopulation()->getTotal());
    }

    public function test_missing_building_material_rejects_without_state_change(): void
    {
        [, $home, $target, $ship] = $this->seed(
            popHomeTotal: 100,
            popHomeAssigned: 50,
            shipType: ShipType::COLONY_SHIP,
            shipReady: true,
        );
        (new StockLedger())->consume($home, ResourceType::COAL, 100);
        $this->em->flush();

        try {
            $this->bus->dispatch(new ColonizePlanetCommand($ship->getId(), $target->getId()));
            self::fail('Ohne Kohle keine Kolonisation');
        } catch (InsufficientColonyProvisionsException $e) {
            self::assertSame(ResourceType::COAL, $e->resource);
        }
        $this->em->clear();

        $home = $this->em->find(Planet::class, $home->getId());
        self::assertSame(2000, $home->getResourceAmount(ResourceType::WATER));
        self::assertSame(700, $home->getResourceAmount(ResourceType::IRON_ORE));
        self::assertSame(100, $home->getPopulation()->getTotal());
        self::assertNull($this->em->find(Planet::class, $target->getId())->getPlayer());
        self::assertNotNull(self::getContainer()->get(ShipRepository::class)->find($ship->getId()));
    }

    public function test_throws_when_ship_not_found(): void
    {
        $this->expectException(ShipNotFoundException::class);
        $this->bus->dispatch(new ColonizePlanetCommand(ShipId::generate(), PlanetId::generate()));
    }

    public function test_throws_when_ship_is_not_colony_ship(): void
    {
        [, , $target, $ship] = $this->seed(
            popHomeTotal: 100,
            popHomeAssigned: 50,
            shipType: ShipType::GENERIC,
            shipReady: true,
        );

        $this->expectException(NotAColonyShipException::class);
        $this->bus->dispatch(new ColonizePlanetCommand($ship->getId(), $target->getId()));
    }

    public function test_throws_when_ship_not_ready(): void
    {
        [, , $target, $ship] = $this->seed(
            popHomeTotal: 100,
            popHomeAssigned: 50,
            shipType: ShipType::COLONY_SHIP,
            shipReady: false,
        );

        $this->expectException(ShipNotReadyException::class);
        $this->bus->dispatch(new ColonizePlanetCommand($ship->getId(), $target->getId()));
    }

    public function test_throws_when_target_planet_not_found(): void
    {
        [, , , $ship] = $this->seed(
            popHomeTotal: 100,
            popHomeAssigned: 50,
            shipType: ShipType::COLONY_SHIP,
            shipReady: true,
        );

        $this->expectException(PlanetNotFoundException::class);
        $this->bus->dispatch(new ColonizePlanetCommand($ship->getId(), PlanetId::generate()));
    }

    public function test_throws_when_target_already_claimed(): void
    {
        [, , $target, $ship] = $this->seed(
            popHomeTotal: 100,
            popHomeAssigned: 50,
            shipType: ShipType::COLONY_SHIP,
            shipReady: true,
        );

        // Anderen Player setzen
        $other = new Player(PlayerId::generate());
        $other->claimPlanet($target);
        $this->em->persist($other);
        $this->em->flush();

        $this->expectException(PlanetAlreadyClaimedException::class);
        $this->bus->dispatch(new ColonizePlanetCommand($ship->getId(), $target->getId()));
    }

    public function test_throws_when_ship_has_no_home_planet(): void
    {
        [, , $target, $ship] = $this->seed(
            popHomeTotal: 100,
            popHomeAssigned: 50,
            shipType: ShipType::COLONY_SHIP,
            shipReady: true,
        );

        // Detache Schiff vom Heimat-Planet
        $ship->setPlanet(null);
        $this->em->flush();

        $this->expectException(ColonyShipNotDockedException::class);
        $this->bus->dispatch(new ColonizePlanetCommand($ship->getId(), $target->getId()));
    }

    public function test_bubble_status_exits_on_second_planet(): void
    {
        // T-150: Player startet in BUBBLE; nach 2. Planeten → EXITED
        [$player, , $target, $ship] = $this->seed(
            popHomeTotal: 100,
            popHomeAssigned: 50,
            shipType: \App\Ship\ValueObject\ShipType::COLONY_SHIP,
            shipReady: true,
        );
        self::assertTrue($player->isInBubble(), 'Player startet in BUBBLE');

        $this->colonize($ship, $target);

        $this->em->clear();
        $reloaded = $this->em->find(\App\Player\Model\Player::class, $player->getId());
        self::assertSame(PlayerBubbleStatus::EXITED, $reloaded->getBubbleStatus());
    }

    public function test_throws_when_player_planet_cap_reached(): void
    {
        // T-101: Player auf Cap (5 Planeten ohne Logistics-Forschung) → cap-violation
        [$player, , $target, $ship] = $this->seed(
            popHomeTotal: 100,
            popHomeAssigned: 50,
            shipType: \App\Ship\ValueObject\ShipType::COLONY_SHIP,
            shipReady: true,
        );
        // Player hat schon 1 Planet (Heimat) — claim weitere 4 → 5/5
        for ($i = 0; $i < 4; $i++) {
            $extra = Planet::generatePlanet(PlanetId::generate());
            $player->claimPlanet($extra);
            $this->em->persist($extra);
        }
        $this->em->flush();

        $this->expectException(PlanetCapReachedException::class);
        $this->bus->dispatch(new ColonizePlanetCommand($ship->getId(), $target->getId()));
    }

    public function test_no_state_change_on_validation_failure(): void
    {
        [, $home, $target, $ship] = $this->seed(
            popHomeTotal: 100,
            popHomeAssigned: 50,
            shipType: ShipType::GENERIC, // not colony
            shipReady: true,
        );

        try {
            $this->bus->dispatch(new ColonizePlanetCommand($ship->getId(), $target->getId()));
        } catch (NotAColonyShipException) {
            // expected
        }

        $this->em->clear();

        $reloadedHome = $this->em->find(Planet::class, $home->getId());
        self::assertSame(100, $reloadedHome->getPopulation()->getTotal());
        self::assertSame(50, $reloadedHome->getPopulation()->getAssigned());

        $reloadedTarget = $this->em->find(Planet::class, $target->getId());
        self::assertNull($reloadedTarget->getPlayer());

        $repo = self::getContainer()->get(ShipRepository::class);
        self::assertNotNull($repo->find($ship->getId()));
    }

    private function colonize(Ship $ship, Planet $target): void
    {
        $fleet = $this->bus->dispatch(new ColonizePlanetCommand($ship->getId(), $target->getId()));
        self::getContainer()->get(FleetArrivalService::class)->resolveArrivedFleets($fleet->getArrivedAt());
    }

    /**
     * @return array{Player, Planet, Planet, Ship}
     */
    private function seed(
        int $popHomeTotal,
        int $popHomeAssigned,
        ShipType $shipType,
        bool $shipReady,
        ?Planet $target = null,
    ): array {
        $player = new Player(PlayerId::generate());
        $home = Planet::generatePlanet(PlanetId::generate());
        BulkShares::set($home, [ResourceType::IRON_ORE->value => 50, ResourceType::COAL->value => 50]);
        $player->claimPlanet($home);

        // T-227: Vorräte für die Siedler
        (new StockLedger())->credit($home, ResourceType::WATER, 2000, null);
        (new StockLedger())->credit($home, ResourceType::FOOD, 2000, null);
        // ... und das Baumaterial ihrer Versorger
        (new StockLedger())->credit($home, ResourceType::IRON_ORE, 700, null);
        (new StockLedger())->credit($home, ResourceType::COAL, 25, null);
        (new StockLedger())->credit($home, ResourceType::OXYGEN, 3, null);
        $home->getPopulation()->grow($popHomeTotal);
        if ($popHomeAssigned > 0) {
            $home->getPopulation()->assign($popHomeAssigned);
        }

        // Target ist ein un-claimed Planet, in keinem Player
        $target ??= Planet::generatePlanet(PlanetId::generate());
        $system = SolarSystem::generate(SolarSystemId::generate());
        $system->addPlanet($home);
        $system->addPlanet($target);
        $this->em->persist($system);

        $ship = new Ship(
            id: ShipId::generate(),
            type: $shipType,
            populationAssigned: $popHomeAssigned,
        );
        $ship->setPlanet($home);
        $ship->setFinishedAt(
            $shipReady
                ? new DateTimeImmutable('-1 hour')
                : new DateTimeImmutable('+1 hour'),
        );

        $this->em->persist($player);
        $this->em->persist($target);
        $this->em->persist($ship);
        $this->em->flush();

        return [$player, $home, $target, $ship];
    }
}
