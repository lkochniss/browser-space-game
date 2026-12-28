<?php

declare(strict_types=1);

namespace App\Tests\Trade\Service;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Fleet\Service\FleetArrivalService;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\POI\Model\AsteroidField;
use App\POI\ValueObject\PoiId;
use App\Resource\Model\Resource;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Command\StartSalvageCommand;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Planet\BulkShares;
use App\Tests\Trade\BindsRoutes;
use App\Trade\Command\CancelRouteCommand;
use App\Trade\Command\CreateFixedRouteCommand;
use App\Trade\Command\CreateSingleTripCommand;
use App\Trade\Command\PauseRouteCommand;
use App\Trade\Command\ResumeRouteCommand;
use App\Trade\Exception\InvalidTradeRouteException;
use App\Trade\Exception\ShipAlreadyBoundException;
use App\Trade\Model\TradeRoute;
use App\Trade\Repository\TradeRouteRepository;
use App\Trade\Service\TradeRouteProcessor;
use App\Trade\ValueObject\RouteGood;
use App\Trade\ValueObject\TradeRouteLeg;
use App\Trade\ValueObject\TradeRouteStatus;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

final class TradeRouteTest extends IntegrationTestCase
{
    use BindsRoutes;

    private CommandBusInterface $bus;
    private TradeRouteProcessor $processor;
    private AdjustableClock $clock;
    private FleetArrivalService $arrival;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
        $this->processor = self::getContainer()->get(TradeRouteProcessor::class);
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->arrival = self::getContainer()->get(FleetArrivalService::class);
    }

    public function test_create_fixed_route_binds_ship(): void
    {
        [$player, $source, $target, $ship] = $this->seedTwoPlanetSetup();

        $route = $this->bus->dispatch(new CreateFixedRouteCommand(
            playerId: $player->getId(),
            shipId: $ship->getId(),
            sourcePlanetId: $source->getId(),
            targetPlanetId: $target->getId(),
            outbound: [new RouteGood(ResourceType::IRON_ORE, 50, 0)],
        ));

        self::assertInstanceOf(TradeRoute::class, $route);
        self::assertSame(TradeRouteStatus::ACTIVE, $route->getStatus());
        self::assertSame(TradeRouteLeg::AT_SOURCE, $route->getCurrentLeg());
        self::assertNotNull($ship->getFleet());
    }

    public function test_create_single_trip_marks_status(): void
    {
        [$player, $source, $target, $ship] = $this->seedTwoPlanetSetup();

        $route = $this->bus->dispatch(new CreateSingleTripCommand(
            playerId: $player->getId(),
            shipId: $ship->getId(),
            sourcePlanetId: $source->getId(),
            targetPlanetId: $target->getId(),
            resource: ResourceType::IRON_ORE,
            qty: 50,
        ));

        self::assertSame(TradeRouteStatus::SINGLE_TRIP, $route->getStatus());
    }

    public function test_ship_already_bound_throws(): void
    {
        [$player, $source, $target, $ship] = $this->seedTwoPlanetSetup();

        $this->bus->dispatch(new CreateFixedRouteCommand(
            playerId: $player->getId(),
            shipId: $ship->getId(),
            sourcePlanetId: $source->getId(),
            targetPlanetId: $target->getId(),
            outbound: [new RouteGood(ResourceType::IRON_ORE, 50, 0)],
        ));

        $this->expectException(ShipAlreadyBoundException::class);
        $this->bus->dispatch(new CreateFixedRouteCommand(
            playerId: $player->getId(),
            shipId: $ship->getId(),
            sourcePlanetId: $source->getId(),
            targetPlanetId: $target->getId(),
            outbound: [new RouteGood(ResourceType::IRON_ORE, 50, 0)],
        ));
    }

    public function test_same_source_target_throws(): void
    {
        [$player, $source, , $ship] = $this->seedTwoPlanetSetup();

        $this->expectException(InvalidTradeRouteException::class);
        $this->bus->dispatch(new CreateFixedRouteCommand(
            playerId: $player->getId(),
            shipId: $ship->getId(),
            sourcePlanetId: $source->getId(),
            targetPlanetId: $source->getId(),
            outbound: [new RouteGood(ResourceType::IRON_ORE, 50, 0)],
        ));
    }

    public function test_processor_advances_at_source_to_going_to_target(): void
    {
        [$player, $source, $target, $ship] = $this->seedTwoPlanetSetup();
        $route = $this->bus->dispatch(new CreateFixedRouteCommand(
            playerId: $player->getId(),
            shipId: $ship->getId(),
            sourcePlanetId: $source->getId(),
            targetPlanetId: $target->getId(),
            outbound: [new RouteGood(ResourceType::IRON_ORE, 50, 0)],
        ));

        $this->processor->runTick();
        $this->em->refresh($route);
        $this->em->refresh($ship);

        self::assertSame(TradeRouteLeg::GOING_TO_TARGET, $route->getCurrentLeg());
        self::assertNull($ship->getPlanet(), 'Ship in Transit hat keinen Planet');
        // Source-Resource verringert um 50
        $this->em->refresh($source);
        self::assertSame(950, $source->getResource(ResourceType::IRON_ORE)->getAmount());
        // Cargo geladen
        self::assertSame(50, $ship->getCargo()->getResource(ResourceType::IRON_ORE));
    }

    public function test_processor_completes_single_trip_after_arrival(): void
    {
        [$player, $source, $target, $ship] = $this->seedTwoPlanetSetup();
        $route = $this->bus->dispatch(new CreateSingleTripCommand(
            playerId: $player->getId(),
            shipId: $ship->getId(),
            sourcePlanetId: $source->getId(),
            targetPlanetId: $target->getId(),
            resource: ResourceType::IRON_ORE,
            qty: 50,
        ));

        // Tick 1 — dispatched
        $this->processor->runTick();
        // Clock voraus → arrival
        $this->clock->advanceSeconds(100_000);
        $this->arrival->resolveArrivedFleets();

        // Tick 2 — AT_TARGET → unload + Single-Trip cancels
        $this->processor->runTick();
        $this->em->refresh($route);
        $this->em->refresh($target);

        self::assertSame(TradeRouteStatus::CANCELLED, $route->getStatus());
        self::assertSame(50, $target->getResource(ResourceType::IRON_ORE)->getAmount());
        self::assertSame(1, $route->getTripCounter());
    }

    public function test_fixed_route_loops_back_to_source(): void
    {
        [$player, $source, $target, $ship] = $this->seedTwoPlanetSetup();
        // Add Return-Resource at Target so Return-Leg can load.
        $target->addResource(Resource::generateWithAmount(ResourceType::COAL, 500));
        BulkShares::set($source, [ResourceType::IRON_ORE->value => 50, ResourceType::COAL->value => 50]);
        $this->em->flush();

        $route = $this->bus->dispatch(new CreateFixedRouteCommand(
            playerId: $player->getId(),
            shipId: $ship->getId(),
            sourcePlanetId: $source->getId(),
            targetPlanetId: $target->getId(),
            outbound: [new RouteGood(ResourceType::IRON_ORE, 50, 0)],
            return: [new RouteGood(ResourceType::COAL, 30, 0)],
        ));

        // Outbound trip
        $this->processor->runTick();
        $this->clock->advanceSeconds(100_000);
        $this->arrival->resolveArrivedFleets();
        $this->processor->runTick(); // AT_TARGET → unload + load return + move
        $this->em->refresh($route);
        self::assertSame(TradeRouteLeg::GOING_TO_SOURCE, $route->getCurrentLeg());

        // T-341: Das Ziel verbraucht alles, sonst wäre die Zielmenge erreicht und die Route wartete.
        $target->getResource(ResourceType::IRON_ORE)->setAmount(0);
        $this->em->flush();

        // Return trip arrival — Loop läuft direkt in nächste Outbound-Leg
        $this->clock->advanceSeconds(100_000);
        $this->arrival->resolveArrivedFleets();
        $this->processor->runTick();
        $this->em->refresh($route);
        $this->em->refresh($source);
        $this->em->refresh($target);

        // Nach Return-Arrival: AT_SOURCE-Logic feuert direkt nächste Outbound →
        // GOING_TO_TARGET. Fixed-Route bleibt ACTIVE.
        self::assertSame(TradeRouteLeg::GOING_TO_TARGET, $route->getCurrentLeg());
        self::assertSame(TradeRouteStatus::ACTIVE, $route->getStatus(), 'Fixed-Route bleibt active');
        // Source bekam 30 COAL (return)
        self::assertSame(30, $source->getResource(ResourceType::COAL)->getAmount());
        // Source IRON_ORE = 1000 - 50 (Outbound-1) - 50 (Outbound-2 nach Reload) = 900
        self::assertSame(900, $source->getResource(ResourceType::IRON_ORE)->getAmount());
        self::assertSame(0, $target->getResource(ResourceType::IRON_ORE)->getAmount());
        // 2 Leg-Completions registered (Outbound + Return)
        self::assertSame(2, $route->getTripCounter());
    }

    public function test_pause_stops_processor(): void
    {
        [$player, $source, $target, $ship] = $this->seedTwoPlanetSetup();
        $route = $this->bus->dispatch(new CreateFixedRouteCommand(
            playerId: $player->getId(),
            shipId: $ship->getId(),
            sourcePlanetId: $source->getId(),
            targetPlanetId: $target->getId(),
            outbound: [new RouteGood(ResourceType::IRON_ORE, 50, 0)],
        ));
        $this->bus->dispatch(new PauseRouteCommand($route->getId()));

        $this->processor->runTick();
        $this->em->refresh($route);

        self::assertSame(TradeRouteStatus::PAUSED, $route->getStatus());
        self::assertSame(TradeRouteLeg::AT_SOURCE, $route->getCurrentLeg(), 'Leg bleibt unverändert');
    }

    public function test_resume_after_pause(): void
    {
        [$player, $source, $target, $ship] = $this->seedTwoPlanetSetup();
        $route = $this->bus->dispatch(new CreateFixedRouteCommand(
            playerId: $player->getId(),
            shipId: $ship->getId(),
            sourcePlanetId: $source->getId(),
            targetPlanetId: $target->getId(),
            outbound: [new RouteGood(ResourceType::IRON_ORE, 50, 0)],
        ));
        $this->bus->dispatch(new PauseRouteCommand($route->getId()));
        $this->bus->dispatch(new ResumeRouteCommand($route->getId()));

        $this->em->refresh($route);
        self::assertSame(TradeRouteStatus::ACTIVE, $route->getStatus());
    }

    public function test_cancel_releases_ship(): void
    {
        [$player, $source, $target, $ship] = $this->seedTwoPlanetSetup();
        $route = $this->bus->dispatch(new CreateFixedRouteCommand(
            playerId: $player->getId(),
            shipId: $ship->getId(),
            sourcePlanetId: $source->getId(),
            targetPlanetId: $target->getId(),
            outbound: [new RouteGood(ResourceType::IRON_ORE, 50, 0)],
        ));
        $fleet = $ship->getFleet();

        $this->bus->dispatch(new CancelRouteCommand($route->getId()));

        $this->em->refresh($ship);
        $this->em->refresh($route);
        self::assertSame(TradeRouteStatus::CANCELLED, $route->getStatus());
        self::assertNull($ship->getFleet());
        // Solo-Fleet wurde entfernt
        $reloadedFleet = $this->em->find(\App\Fleet\Model\Fleet::class, $fleet->getId());
        self::assertNull($reloadedFleet);
    }

    public function test_empty_source_stops_gracefully(): void
    {
        [$player, $source, $target, $ship] = $this->seedTwoPlanetSetup();
        $source->getResource(ResourceType::IRON_ORE)->setAmount(0);
        $this->em->flush();

        $route = $this->bus->dispatch(new CreateFixedRouteCommand(
            playerId: $player->getId(),
            shipId: $ship->getId(),
            sourcePlanetId: $source->getId(),
            targetPlanetId: $target->getId(),
            outbound: [new RouteGood(ResourceType::IRON_ORE, 50, 0)],
        ));

        $this->processor->runTick();
        $this->em->refresh($route);

        // Bleibt in AT_SOURCE, kein State-Change weil leer
        self::assertSame(TradeRouteLeg::AT_SOURCE, $route->getCurrentLeg());
        self::assertSame(TradeRouteStatus::ACTIVE, $route->getStatus());
    }

    /**
     * T-236. Ziel: 2480 Eisenerz = 4960 m³, frei 40 m³ = 20 Stück. Ein Depot (+1000 m³) fasst alle 50.
     *
     * @return iterable<string, array{string, int, int}>
     */
    public static function targetWarehouseCases(): iterable
    {
        yield 'under construction' => ['+1 year', 2500, 30];
        yield 'finished' => ['-1 hour', 2530, 0];
    }

    #[DataProvider('targetWarehouseCases')]
    public function test_unload_at_target_respects_warehouse_completion(string $finishedIn, int $stored, int $left): void
    {
        [$player, $source, $target, $ship] = $this->seedTwoPlanetSetup();
        $target->addResource(Resource::generateWithAmount(ResourceType::IRON_ORE, 2480));
        $this->addWarehouse($target, $finishedIn);
        $this->bus->dispatch(new CreateSingleTripCommand(
            playerId: $player->getId(),
            shipId: $ship->getId(),
            sourcePlanetId: $source->getId(),
            targetPlanetId: $target->getId(),
            resource: ResourceType::IRON_ORE,
            qty: 50,
        ));

        $this->processor->runTick();
        $this->clock->advanceSeconds(100_000);
        $this->arrival->resolveArrivedFleets();
        $this->processor->runTick();

        self::assertSame($stored, $target->getResource(ResourceType::IRON_ORE)->getAmount());
        self::assertSame($left, $ship->getCargo()->getResource(ResourceType::IRON_ORE));
    }

    /**
     * T-236. Quelle nach dem Beladen: 4960 m³, frei 40 m³ = 22 Kohle. Ein Lager fasst alle 30.
     *
     * @return iterable<string, array{string, int}>
     */
    public static function sourceWarehouseCases(): iterable
    {
        yield 'under construction' => ['+1 year', 22];
        yield 'finished' => ['-1 hour', 30];
    }

    #[DataProvider('sourceWarehouseCases')]
    public function test_return_unload_respects_warehouse_completion(string $finishedIn, int $stored): void
    {
        [$player, $source, $target, $ship] = $this->seedTwoPlanetSetup();
        $source->getResource(ResourceType::IRON_ORE)->setAmount(2530);
        BulkShares::set($source, [ResourceType::IRON_ORE->value => 50, ResourceType::COAL->value => 50]);
        $target->addResource(Resource::generateWithAmount(ResourceType::COAL, 500));
        $this->addWarehouse($source, $finishedIn);
        $this->bus->dispatch(new CreateFixedRouteCommand(
            playerId: $player->getId(),
            shipId: $ship->getId(),
            sourcePlanetId: $source->getId(),
            targetPlanetId: $target->getId(),
            outbound: [new RouteGood(ResourceType::IRON_ORE, 50, 0)],
            return: [new RouteGood(ResourceType::COAL, 30, 0)],
        ));

        $this->processor->runTick();
        $this->clock->advanceSeconds(100_000);
        $this->arrival->resolveArrivedFleets();
        $this->processor->runTick();
        $this->clock->advanceSeconds(100_000);
        $this->arrival->resolveArrivedFleets();
        $this->processor->runTick();

        self::assertSame($stored, $source->getResource(ResourceType::COAL)->getAmount());
    }

    /** T-331: Barren landen ohne Raumhafen nicht: die Route wartet beladen oder leer, statt sie herumzufahren. */
    public function test_bars_wait_for_a_spaceport_at_the_target(): void
    {
        [$player, $source, $target, $ship] = $this->seedTwoPlanetSetup();
        $source->addResource(Resource::generateWithAmount(ResourceType::IRON_BAR, 50));
        $spaceport = $target->getBuildings()->first();
        $target->getBuildings()->clear();
        $this->em->flush();
        $route = $this->bus->dispatch(new CreateSingleTripCommand(
            $player->getId(), $ship->getId(), $source->getId(), $target->getId(), ResourceType::IRON_BAR, 50,
        ));

        $this->processor->runTick();
        self::assertSame([TradeRouteLeg::AT_SOURCE, 0], [$route->getCurrentLeg(), $ship->getCargo()->getTotalUnits()]);
        self::assertSame(TradeRouteStatus::SINGLE_TRIP, $route->getStatus());

        $target->addBuilding($spaceport);
        $this->processor->runTick();
        self::assertSame(TradeRouteLeg::GOING_TO_TARGET, $route->getCurrentLeg());

        // Unterwegs abgerissen
        $target->getBuildings()->clear();
        $this->clock->advanceSeconds(100_000);
        $this->arrival->resolveArrivedFleets();
        $this->processor->runTick();
        self::assertSame([TradeRouteLeg::AT_TARGET, 50, 0], [$route->getCurrentLeg(), $ship->getCargo()->getTotalUnits(), $route->getTripCounter()]);

        $target->addBuilding($spaceport);
        $this->processor->runTick();
        self::assertSame(50, $target->getResourceAmount(ResourceType::IRON_BAR));
        self::assertSame(TradeRouteStatus::CANCELLED, $route->getStatus());
    }

    /** @return iterable<string, array{?int, int, int}> freier Platz, angekommen, an Bord geblieben */
    public static function routeRoom(): iterable
    {
        yield 'enough room' => [null, 40, 0];
        yield 'room for 8' => [8, 8, 40];
        yield 'full' => [0, 0, 50];
    }

    /** T-331: Auch Routen verlieren 20 %, und was nicht passt, bleibt an Bord. */
    #[DataProvider('routeRoom')]
    public function test_a_route_without_a_spaceport_loses_cargo_on_entry_and_keeps_what_does_not_fit(?int $room, int $arrives, int $stays): void
    {
        [$player, $source, $target, $ship] = $this->seedTwoPlanetSetup();
        $target->getBuildings()->clear();
        $stock = $target->ensureResource(ResourceType::IRON_ORE);
        if ($room !== null) {
            $stock->setAmount($target->maxAddableQuantity(ResourceType::IRON_ORE, PHP_INT_MAX, $this->clock->now()) - $room);
        }
        $before = $stock->getAmount();
        $this->em->flush();
        $this->bus->dispatch(new CreateSingleTripCommand(
            $player->getId(), $ship->getId(), $source->getId(), $target->getId(), ResourceType::IRON_ORE, 50,
        ));

        $this->processor->runTick();
        $this->clock->advanceSeconds(100_000);
        $this->arrival->resolveArrivedFleets();
        $this->processor->runTick();
        $this->processor->runTick();

        self::assertSame($before + $arrives, $target->getResourceAmount(ResourceType::IRON_ORE));
        self::assertSame($stays, $ship->getCargo()->getResource(ResourceType::IRON_ORE));
    }

    /** T-331: Die Quelle nimmt keine Barren an: die Route fliegt ohne Rückfracht und läuft weiter. */
    public function test_return_cargo_the_source_refuses_is_not_loaded(): void
    {
        [$player, $source, $target, $ship] = $this->seedTwoPlanetSetup();
        $source->getBuildings()->clear();
        $target->addResource(Resource::generateWithAmount(ResourceType::IRON_BAR, 40));
        $this->em->flush();
        $route = $this->bus->dispatch(new CreateFixedRouteCommand(
            $player->getId(), $ship->getId(), $source->getId(), $target->getId(),
            [new RouteGood(ResourceType::IRON_ORE, 50, 0)], [new RouteGood(ResourceType::IRON_BAR, 30, 0)],
        ));

        $this->flyLeg();
        $this->processor->runTick();

        self::assertSame(TradeRouteLeg::GOING_TO_SOURCE, $route->getCurrentLeg());
        self::assertSame(0, $ship->getCargo()->getTotalUnits());
        self::assertSame(40, $target->getResourceAmount(ResourceType::IRON_BAR));

        $target->getResource(ResourceType::IRON_ORE)->setAmount(0);
        $this->clock->advanceSeconds(100_000);
        $this->arrival->resolveArrivedFleets();
        $this->processor->runTick();
        // Zurück an der Quelle beginnt die nächste Runde: wieder mit Erz zum Ziel.
        self::assertSame(TradeRouteLeg::GOING_TO_TARGET, $route->getCurrentLeg());
        self::assertSame(50, $ship->getCargo()->getResource(ResourceType::IRON_ORE));
    }

    /** T-331: Fehlt der Raumhafen erst beim Rückflug, bleiben die Barren an Bord. */
    public function test_return_bars_wait_on_board_when_the_source_lost_its_spaceport(): void
    {
        [$player, $source, $target, $ship] = $this->seedTwoPlanetSetup();
        $target->addResource(Resource::generateWithAmount(ResourceType::IRON_BAR, 40));
        $this->em->flush();
        $route = $this->bus->dispatch(new CreateFixedRouteCommand(
            $player->getId(), $ship->getId(), $source->getId(), $target->getId(),
            [new RouteGood(ResourceType::IRON_ORE, 50, 0)], [new RouteGood(ResourceType::IRON_BAR, 30, 0)],
        ));

        $this->flyLeg();
        $this->processor->runTick();
        self::assertSame(30, $ship->getCargo()->getResource(ResourceType::IRON_BAR));
        $source->getBuildings()->clear();
        $this->clock->advanceSeconds(100_000);
        $this->arrival->resolveArrivedFleets();
        $this->processor->runTick();
        $this->processor->runTick();

        self::assertSame(TradeRouteLeg::GOING_TO_SOURCE, $route->getCurrentLeg());
        self::assertSame(30, $ship->getCargo()->getResource(ResourceType::IRON_BAR));
        self::assertSame(0, $source->getResourceAmount(ResourceType::IRON_BAR));
    }

    /**
     * T-342: Die Route lädt und schickt die Flotte dann los, ohne dazwischen zu speichern. Die Abrechnung der Bergung lädt das Schiff
     * neu und darf die Fracht dabei nicht verlieren, auch nicht in der Transaktion des Welt-Ticks.
     */
    public function test_departure_of_a_salvaging_ship_keeps_the_cargo_just_loaded(): void
    {
        [$player, $source, $target] = $this->seedTwoPlanetSetup();
        $ship = new Ship(id: ShipId::generate(), type: ShipType::SALVAGE, populationAssigned: 25, cargoVolumeCapacity: 500);
        $ship->setPlanet($source);
        $ship->setFinishedAt(new DateTimeImmutable('-1 hour'));
        $field = new AsteroidField(PoiId::generate(), $source->getSolarSystem(), 'Feld', [ResourceType::COPPER_ORE->value => 1000]);
        $this->em->persist($ship);
        $this->em->persist($field);
        $this->em->flush();
        $this->bindRoute($ship, $source, $target, new RouteGood(ResourceType::IRON_ORE, 50, 0));
        $this->bus->dispatch(new StartSalvageCommand($ship->getId(), $field->getId(), ResourceType::COPPER_ORE));
        $this->clock->advanceSeconds(120);

        $this->em->wrapInTransaction(fn () => $this->processor->runTick());

        $this->em->clear();
        $ship = $this->em->find(Ship::class, $ship->getId());
        self::assertTrue($ship->getFleet()->isInTransit());
        self::assertSame(50, $ship->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertSame(100, $ship->getCargo()->getResource(ResourceType::COPPER_ORE));
        self::assertSame(950, $this->em->find(Planet::class, $source->getId())->getResourceAmount(ResourceType::IRON_ORE));
        self::assertSame(900, $this->em->find(AsteroidField::class, $field->getId())->getAmount(ResourceType::COPPER_ORE));
    }

    /** T-240: Fortsetzen ändert die Art nicht, die Einzelfahrt endet nach der Lieferung. */
    #[DataProvider('pausedWhen')]
    public function test_a_resumed_single_trip_stays_a_single_trip(bool $inFlight): void
    {
        [$player, $source, $target, $ship] = $this->seedTwoPlanetSetup();
        $route = $this->bus->dispatch(new CreateSingleTripCommand(
            $player->getId(), $ship->getId(), $source->getId(), $target->getId(), ResourceType::IRON_ORE, 50,
        ));
        if ($inFlight) {
            $this->processor->runTick();
        }
        $this->bus->dispatch(new PauseRouteCommand($route->getId()));
        $this->bus->dispatch(new ResumeRouteCommand($route->getId()));
        self::assertSame(TradeRouteStatus::SINGLE_TRIP, $route->getStatus());

        $this->flyLeg();

        self::assertSame(TradeRouteStatus::CANCELLED, $route->getStatus());
        self::assertSame(1, $route->getTripCounter());
        self::assertFalse($ship->getFleet()->isInTransit());
        self::assertSame(950, $source->getResourceAmount(ResourceType::IRON_ORE));
    }

    /** @return iterable<string, array{bool}> */
    public static function pausedWhen(): iterable
    {
        yield 'before departure' => [false];
        yield 'in flight' => [true];
    }

    /** T-240: Das volle Ziel hält die Route auf. Erst wenn alles abgeladen ist, zählt die Fahrt. */
    #[DataProvider('targetRoom')]
    public function test_a_full_target_keeps_the_route_waiting_with_the_rest_on_board(int $room): void
    {
        [$player, $source, $target, $ship] = $this->seedTwoPlanetSetup();
        $stock = $target->ensureResource(ResourceType::IRON_ORE);
        $full = $target->maxAddableQuantity(ResourceType::IRON_ORE, PHP_INT_MAX, $this->clock->now());
        $route = $this->bus->dispatch(new CreateFixedRouteCommand(
            $player->getId(), $ship->getId(), $source->getId(), $target->getId(), [new RouteGood(ResourceType::IRON_ORE, 50, 0)],
        ));

        $this->processor->runTick();
        // T-341: Voll wird es erst unterwegs, vorher hätte die Route nur geladen, was passt.
        $stock->setAmount($full - $room);
        $this->clock->advanceSeconds(100_000);
        $this->arrival->resolveArrivedFleets();
        $this->processor->runTick();
        $this->processor->runTick();

        self::assertSame([TradeRouteStatus::ACTIVE, TradeRouteLeg::AT_TARGET, 0], [$route->getStatus(), $route->getCurrentLeg(), $route->getTripCounter()]);
        self::assertSame(50 - $room, $ship->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertSame($full, $stock->getAmount());
        self::assertFalse($ship->getFleet()->isInTransit());

        // Teilweise Platz: es geht weiter ab, die Route wartet noch.
        $stock->setAmount($full - 1);
        $this->processor->runTick();
        self::assertSame([TradeRouteLeg::AT_TARGET, 49 - $room], [$route->getCurrentLeg(), $ship->getCargo()->getResource(ResourceType::IRON_ORE)]);

        $stock->setAmount(0);
        $this->processor->runTick();

        self::assertSame([TradeRouteLeg::GOING_TO_SOURCE, 1], [$route->getCurrentLeg(), $route->getTripCounter()]);
        self::assertSame(49 - $room, $stock->getAmount());
        self::assertSame(0, $ship->getCargo()->getTotalUnits());
    }

    /** @return iterable<string, array{int}> */
    public static function targetRoom(): iterable
    {
        yield 'full' => [0];
        yield 'room for 8' => [8];
    }

    /** T-240: Auch die Einzelfahrt endet erst, wenn die ganze Fracht abgeladen ist. */
    public function test_a_single_trip_ends_only_when_everything_is_unloaded(): void
    {
        [$player, $source, $target, $ship] = $this->seedTwoPlanetSetup();
        $stock = $target->ensureResource(ResourceType::IRON_ORE);
        $stock->setAmount($target->maxAddableQuantity(ResourceType::IRON_ORE, PHP_INT_MAX, $this->clock->now()));
        $this->em->flush();
        $route = $this->bus->dispatch(new CreateSingleTripCommand(
            $player->getId(), $ship->getId(), $source->getId(), $target->getId(), ResourceType::IRON_ORE, 50,
        ));

        $this->flyLeg();
        self::assertSame(TradeRouteStatus::SINGLE_TRIP, $route->getStatus());

        $stock->setAmount(0);
        $this->processor->runTick();

        self::assertSame(TradeRouteStatus::CANCELLED, $route->getStatus());
        self::assertSame(50, $stock->getAmount());
    }

    /**
     * T-240/T-331: Ohne Raumhafen kostet häppchenweises Nachladen nicht mehr als Entladen am Stück, und nichts bleibt hängen.
     *
     * @return iterable<string, array{int, int}> Fracht, angekommen
     */
    public static function trickledCargo(): iterable
    {
        yield 'whole lots' => [50, 40];
        yield 'with a remainder' => [48, 38];
        yield 'less than one lot' => [3, 2];
    }

    #[DataProvider('trickledCargo')]
    public function test_topping_up_in_small_steps_without_a_spaceport_loses_no_more_than_at_once(int $cargo, int $arrives): void
    {
        [$player, $source, $target, $ship] = $this->seedTwoPlanetSetup();
        $target->getBuildings()->clear();
        $stock = $target->ensureResource(ResourceType::IRON_ORE);
        $stock->setAmount($target->maxAddableQuantity(ResourceType::IRON_ORE, PHP_INT_MAX, $this->clock->now()));
        $this->em->flush();
        $route = $this->bus->dispatch(new CreateSingleTripCommand(
            $player->getId(), $ship->getId(), $source->getId(), $target->getId(), ResourceType::IRON_ORE, $cargo,
        ));
        $this->flyLeg();

        $delivered = 0;
        for ($tick = 0; $tick < 100 && $route->getStatus() !== TradeRouteStatus::CANCELLED; ++$tick) {
            // Der Verbrauch macht je Tick eine Einheit frei.
            $stock->setAmount($stock->getAmount() - 1);
            $before = $stock->getAmount();
            $this->processor->runTick();
            $delivered += $stock->getAmount() - $before;
        }

        self::assertSame(TradeRouteStatus::CANCELLED, $route->getStatus());
        self::assertSame(0, $ship->getCargo()->getTotalUnits());
        self::assertSame($arrives, $delivered);
    }

    /** Laden, hinfliegen, als angekommen vormerken. Das Entladen macht der nächste Tick. */
    /** T-357: Bei 0 % lädt die Route nichts, nach dem Neuaufteilen kommt die Ware an. */
    public function test_a_route_waits_for_a_share_at_the_target(): void
    {
        [$player, $source, $target, $ship] = $this->seedTwoPlanetSetup();
        BulkShares::set($target, [ResourceType::COAL->value => 100]);
        $this->em->flush();
        $this->bus->dispatch(new CreateFixedRouteCommand(
            $player->getId(), $ship->getId(), $source->getId(), $target->getId(), [new RouteGood(ResourceType::IRON_ORE, 50, 0)],
        ));

        $this->flyLeg();

        self::assertSame(1000, $source->getResourceAmount(ResourceType::IRON_ORE));
        self::assertSame(0, $ship->getCargo()->getTotalUnits());
        self::assertSame(0, $target->getResourceAmount(ResourceType::IRON_ORE));

        BulkShares::set($target, [ResourceType::IRON_ORE->value => 50]);
        $this->em->flush();
        $this->flyLeg();
        $this->flyLeg();

        self::assertSame(50, $target->getResourceAmount(ResourceType::IRON_ORE));
    }

    private function flyLeg(): void
    {
        $this->processor->runTick();
        $this->clock->advanceSeconds(100_000);
        $this->arrival->resolveArrivedFleets();
        $this->processor->runTick();
    }

    private function addWarehouse(Planet $planet, string $finishedIn): void
    {
        $warehouse = Building::createNewBuilding(BuildingType::DEPOT);
        $warehouse->setFinishedAt($this->clock->now()->modify($finishedIn));
        $planet->addBuilding($warehouse, $this->clock->now());
        $this->em->flush();
    }

    /**
     * @return array{Player, Planet, Planet, Ship}
     */
    private function seedTwoPlanetSetup(): array
    {
        $player = new Player(PlayerId::generate());
        $system = new SolarSystem(SolarSystemId::generate(), 'TestSys');

        $source = Planet::generatePlanet(PlanetId::generate());
        $source->setSolarSystem($system);
        $player->claimPlanet($source);

        $target = Planet::generatePlanet(PlanetId::generate());
        $target->setSolarSystem($system);
        $player->claimPlanet($target);

        // T-331: Mit Raumhäfen kommt alles an.
        foreach ([$source, $target] as $planet) {
            $planet->addBuilding(Building::createNewBuilding(BuildingType::SPACEPORT));
        }

        $source->addResource(Resource::generateWithAmount(ResourceType::IRON_ORE, 1000));
        foreach (Ship::TANK_RESOURCES as $supply) {
            $source->addResource(Resource::generateWithAmount($supply, 300));
        }

        $ship = new Ship(
            id: ShipId::generate(),
            type: ShipType::TRANSPORT_MEDIUM,
            populationAssigned: 25,
            cargoVolumeCapacity: 500,
        );
        $ship->setPlanet($source);
        $ship->setFinishedAt(new DateTimeImmutable('-1 hour'));

        $this->em->persist($player);
        $this->em->persist($system);
        $this->em->persist($ship);
        $this->em->flush();

        return [$player, $source, $target, $ship];
    }
}
