<?php

declare(strict_types=1);

namespace App\Tests\Trade\Service;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\ClockInterface;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Fleet\Command\MoveFleetCommand;
use App\Fleet\Exception\InterSystemTravelLockedException;
use App\Fleet\Exception\JumpRangeExceededException;
use App\Fleet\Service\DriveService;
use App\Fleet\Service\FleetRouteService;
use App\Fleet\Service\FlightPlanner;
use App\Fleet\Service\MoveFleetCommandService;
use App\Fleet\Service\StopoverSupplyService;
use App\Fleet\ValueObject\FleetId;
use App\Fleet\ValueObject\PreparedFlight;
use App\GameState\Service\RefusalText;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\POI\Model\AsteroidField;
use App\POI\ValueObject\PoiId;
use App\Research\Model\PlayerResearch;
use App\Research\Repository\PlayerResearchRepository;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Ship\Command\StartSalvageCommand;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\Repository\SolarSystemRepository;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Planet\BulkShares;
use App\Tests\Planet\KeepsEmptyColonies;
use App\Tests\Tick\WorldSnapshots;
use App\Tests\Trade\BindsRoutes;
use App\Tick\Service\TimeAdvanceService;
use App\Trade\Command\CancelRouteCommand;
use App\Trade\Command\CreateFixedRouteCommand;
use App\Trade\Command\CreateSingleTripCommand;
use App\Trade\Command\PauseRouteCommand;
use App\Trade\Command\ResumeRouteCommand;
use App\Trade\Model\TradeRoute;
use App\Trade\Repository\TradeRouteRepository;
use App\Trade\Service\EndTradeRouteService;
use App\Trade\Service\RoundTripPlanner;
use App\Trade\Service\TradeRouteDepartures;
use App\Trade\Service\TradeRouteLoadPlanner;
use App\Trade\Service\TradeRouteProcessor;
use App\Trade\ValueObject\RouteGood;
use App\Trade\ValueObject\TradeRouteLeg;
use App\Trade\ValueObject\TradeRoutePauseReason;
use App\Trade\ValueObject\TradeRouteStatus;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;

/**
 * T-290: Handelsrouten laufen im Welt-Tick, ohne dass ein Test ihren Processor selbst ruft.
 */
final class TradeRouteWorldTickTest extends IntegrationTestCase
{
    use KeepsEmptyColonies;
    use BindsRoutes;
    use WorldSnapshots;

    private const TICK = 900;

    private AdjustableClock $clock;
    private CommandBusInterface $bus;
    private PlayerId $playerId;
    private PlanetId $homeId;
    private PlanetId $colonyId;

    protected function setUp(): void
    {
        parent::setUp();
        self::keepEmptyColonies();
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
        $player = self::getContainer()->get(DemoSession::class)->reset();
        $this->playerId = $player->getId();
        $home = $player->getPlanets()->first();
        $this->homeId = $home->getId();

        $colony = Planet::generatePlanet(PlanetId::generate());
        $player->claimPlanet($colony);
        $home->getSolarSystem()->addPlanet($colony);
        $colony->addBuilding(Building::createNewBuilding(BuildingType::SPACEPORT));
        $this->em->persist($colony);
        $this->colonyId = $colony->getId();
        foreach ([$home, $colony] as $planet) {
            foreach (Ship::TANK_RESOURCES as $supply) {
                $planet->ensureResource($supply)->setAmount(500);
            }
        }
        $home->ensureResource(ResourceType::COAL)->setAmount(400);
        BulkShares::set($home, [ResourceType::IRON_ORE->value => 50, ResourceType::COAL->value => 50]);
        BulkShares::set($colony, [ResourceType::IRON_ORE->value => 50, ResourceType::COAL->value => 50]);
        $this->em->flush();
    }

    public function test_a_route_flies_unloads_and_returns_through_world_ticks_alone(): void
    {
        // 90 m³ fassen 50 Kohle.
        $route = $this->fixed($this->ship(cargo: 90), 300);

        $legs = [];
        for ($tick = 0; $tick < 12; ++$tick) {
            $this->advance(self::TICK);
            $legs[] = $this->reload($route)->getCurrentLeg();
        }

        // Ankommen, abladen und neu starten geschieht im selben Tick: eine kurze Strecke dauert genau einen.
        self::assertSame([TradeRouteLeg::GOING_TO_TARGET, TradeRouteLeg::GOING_TO_SOURCE, TradeRouteLeg::GOING_TO_TARGET], array_slice($legs, 0, 3));
        // Mindestens zwei volle Runden: hin, zurück, hin, zurück.
        self::assertGreaterThanOrEqual(4, $this->reload($route)->getTripCounter());
        self::assertGreaterThanOrEqual(100, $this->colony()->getResourceAmount(ResourceType::COAL));
        self::assertSame(
            400,
            $this->home()->getResourceAmount(ResourceType::COAL) + $this->colony()->getResourceAmount(ResourceType::COAL) + $this->coalAboard($route),
        );
        self::assertSame(TradeRouteStatus::ACTIVE, $this->reload($route)->getStatus());
    }

    public function test_a_single_trip_ends_through_world_ticks_with_the_fleet_at_the_target(): void
    {
        $route = $this->bus->dispatch(new CreateSingleTripCommand($this->playerId, $this->ship()->getId(), $this->homeId, $this->colonyId, ResourceType::COAL, 50));

        $this->advance(12 * self::TICK);

        $route = $this->reload($route);
        self::assertSame([TradeRouteStatus::CANCELLED, 1], [$route->getStatus(), $route->getTripCounter()]);
        self::assertSame(50, $this->colony()->getResourceAmount(ResourceType::COAL));
        self::assertTrue($route->getBoundShip()->getFleet()->isAtOwnPlanet());
    }

    /** @return iterable<string, array{list<int>}> */
    public static function splits(): iterable
    {
        yield 'einzelne Ticks' => [array_fill(0, 40, self::TICK)];
        yield 'ungleiche Schritte neben der Tick-Grenze' => [[60, 840, 1, 899, 7200, 13, 5000, 20_000, 1987]];
    }

    /**
     * Mit Rückfracht, vollem Ziel und zwei Routen auf demselben Lager. Ein Schiff birgt noch, bis die Route es holt.
     *
     * @param list<int> $steps
     */
    #[DataProvider('splits')]
    public function test_one_long_jump_equals_many_short_ones(array $steps): void
    {
        self::assertSame(40 * self::TICK, array_sum($steps));
        $this->colony()->ensureResource(ResourceType::IRON_ORE)->setAmount(500);
        $this->colony()->getPopulation()->grow(60);
        foreach ([ResourceType::COAL, ...Ship::TANK_RESOURCES] as $type) {
            $this->home()->ensureResource($type)->setAmount(2000);
        }
        $this->fixed($this->ship(cargo: 100), 1500, ResourceType::IRON_ORE, 2000);
        $this->fixed($this->ship(cargo: 60), 1500);
        $miner = $this->ship(ShipType::SALVAGE, 5000);
        $field = new AsteroidField(PoiId::generate(), $this->home()->getSolarSystem(), 'Feld', [ResourceType::COPPER_ORE->value => 4000]);
        $this->em->persist($field);
        $this->em->flush();
        $this->bindRoute($miner, $this->home(), $this->colony(), new RouteGood(ResourceType::WATER, 900, 0));
        $this->bus->dispatch(new StartSalvageCommand($miner->getId(), $field->getId(), ResourceType::COPPER_ORE));
        $save = $this->dump();
        $start = $this->clock->now();

        $this->advance(array_sum($steps));
        $atOnce = $this->comparable($this->dump());
        $this->restore($save, $start);
        foreach ($steps as $seconds) {
            $this->advance($seconds);
        }

        self::assertSame($atOnce, $this->comparable($this->dump()));
        foreach ($this->routes() as $route) {
            self::assertGreaterThanOrEqual(2, $route->getTripCounter());
        }
        self::assertNotSame($this->comparable($save)['pois'], $atOnce['pois']);
    }

    /** Der Abriss des Depots an der Quelle wird zwischen zwei Ticks fällig: der Überschuss verfällt, bevor die Route lädt, nicht danach. */
    public function test_storage_lost_by_a_demolition_between_two_ticks_expires_before_the_route_loads(): void
    {
        $colony = $this->colony();
        BulkShares::set($colony, [ResourceType::COAL->value => 100]);
        $base = $colony->maxAddableQuantity(ResourceType::COAL, PHP_INT_MAX, $this->clock->now());
        $depot = Building::createNewBuilding(BuildingType::DEPOT, StorageKind::BULK);
        $depot->startDemolition($this->clock->now()->modify('+2000 seconds'));
        $colony->addBuilding($depot);
        // Nach der ersten Ladung liegen 100 mehr da, als ohne Depot passen.
        $colony->ensureResource(ResourceType::COAL)->setAmount($base + 150);
        $ship = $this->ship(cargo: 90);
        $ship->setPlanet($colony);
        $this->em->flush();
        // Abflug in Tick 1, am Ziel in Tick 2, zurück und neu beladen in Tick 3.
        $route = $this->bus->dispatch(new CreateFixedRouteCommand($this->playerId, $ship->getId(), $this->colonyId, $this->homeId, [new RouteGood(ResourceType::COAL, 1000, 0)]));
        $save = $this->dump();
        $start = $this->clock->now();

        $this->advance(3 * self::TICK);
        $atOnce = $this->comparable($this->dump());
        self::assertSame([$base - 50, 50, 2], [$this->colony()->getResourceAmount(ResourceType::COAL), $this->coalAboard($route), $this->reload($route)->getTripCounter()]);
        $this->restore($save, $start);
        foreach ([self::TICK, self::TICK, 200, 700] as $seconds) {
            $this->advance($seconds);
        }

        self::assertSame($atOnce, $this->comparable($this->dump()));
    }

    /** Ohne die Tick-Zeit flöge die Flotte erst zur Zeit der Uhr los und käme im selben Sprung nie an. */
    public function test_the_fleet_departs_at_the_time_of_the_tick(): void
    {
        $route = $this->fixed($this->ship(), 50);
        $this->clock->advanceSeconds(10 * self::TICK);

        self::getContainer()->get(TradeRouteProcessor::class)->runTick(new DateTimeImmutable('2030-01-01 12:15:00'));

        self::assertSame('12:15:00', $route->getBoundShip()->getFleet()->getDepartedAt()->format('H:i:s'));
    }

    public function test_at_a_full_target_the_fleet_waits_with_its_cargo_and_burns_no_supplies(): void
    {
        $route = $this->fixed($this->ship(), 50);
        $this->advance(self::TICK);
        // T-341: Voll wird es erst unterwegs, vorher hätte die Route nicht geladen.
        $this->fillColony();
        $this->advance(5 * self::TICK);
        $route = $this->reload($route);
        self::assertSame([TradeRouteLeg::AT_TARGET, 0], [$route->getCurrentLeg(), $route->getTripCounter()]);
        $tank = $route->getBoundShip()->getTankTicks();
        $supplies = $this->supplies();

        $this->advance(20 * self::TICK);

        $route = $this->reload($route);
        self::assertSame([TradeRouteStatus::ACTIVE, TradeRouteLeg::AT_TARGET, 0], [$route->getStatus(), $route->getCurrentLeg(), $route->getTripCounter()]);
        self::assertSame(50, $this->coalAboard($route));
        self::assertSame($tank, $route->getBoundShip()->getTankTicks());
        self::assertSame($supplies, $this->supplies());
        self::assertSame(350, $this->home()->getResourceAmount(ResourceType::COAL));

        // Platz: die Route läuft von allein weiter.
        $this->colony()->ensureResource(ResourceType::COAL)->setAmount(0);
        $this->em->flush();
        $this->advance(self::TICK);
        self::assertSame([TradeRouteLeg::GOING_TO_SOURCE, 1], [$this->reload($route)->getCurrentLeg(), $this->reload($route)->getTripCounter()]);
    }

    /** T-341: Warten auf Rückfracht hielte die nächste Lieferung auf. */
    public function test_missing_return_cargo_does_not_hold_the_route_at_the_target(): void
    {
        $route = $this->fixed($this->ship(), 50, ResourceType::IRON_ORE, 5000);
        $this->colony()->ensureResource(ResourceType::IRON_ORE)->setAmount(0);
        $this->em->flush();

        $this->advance(6 * self::TICK);

        // Hin und zurück, dann ist die Zielmenge erreicht.
        $route = $this->reload($route);
        self::assertSame([TradeRouteLeg::AT_SOURCE, 2, 0], [$route->getCurrentLeg(), $route->getTripCounter(), $this->coalAboard($route)]);
        self::assertSame(50, $this->colony()->getResourceAmount(ResourceType::COAL));
    }

    public function test_waiting_for_supplies_at_the_target_counts_the_delivery_once(): void
    {
        $ship = $this->ship();
        $route = $this->fixed($ship, 50);
        $this->advance(self::TICK);
        $this->reload($route)->getBoundShip()->setSupplies(0, 0, 0);
        foreach (Ship::TANK_RESOURCES as $supply) {
            $this->colony()->ensureResource($supply)->setAmount(0);
        }
        $this->em->flush();

        $this->advance(10 * self::TICK);

        $route = $this->reload($route);
        self::assertSame([TradeRouteLeg::AT_TARGET, 1], [$route->getCurrentLeg(), $route->getTripCounter()]);
    }

    /** Auch ein Umweg des Spielers macht aus einer Lieferung keine zwei. */
    public function test_a_delivery_is_not_counted_again_after_the_fleet_was_sent_away_and_back(): void
    {
        $route = $this->fixed($this->ship(), 50);
        $this->advance(self::TICK);
        $this->reload($route)->getBoundShip()->setSupplies(0, 0, 0);
        $this->setColonySupplies(0);
        $this->advance(5 * self::TICK);
        // Geliefert, ohne Vorrat für den Heimweg.
        self::assertSame([TradeRouteLeg::AT_TARGET, 1], [$this->reload($route)->getCurrentLeg(), $this->reload($route)->getTripCounter()]);
        $this->setColonySupplies(500);
        $this->bus->dispatch(new MoveFleetCommand($this->reload($route)->getBoundShip()->getFleet()->getId(), $this->homeId));
        $this->advance(6 * self::TICK);
        self::assertSame(TradeRoutePauseReason::FLEET_ELSEWHERE, $this->reload($route)->getPauseReason());

        $this->bus->dispatch(new ResumeRouteCommand($route->getId()));
        $this->advance(6 * self::TICK);

        // Zum Ziel und zurück: gezählt wird nur noch die Rückkehr.
        $route = $this->reload($route);
        self::assertSame([TradeRouteStatus::ACTIVE, TradeRouteLeg::AT_SOURCE, 2], [$route->getStatus(), $route->getCurrentLeg(), $route->getTripCounter()]);
        self::assertNull($route->getPauseReason());
    }

    private function setColonySupplies(int $amount): void
    {
        foreach (Ship::TANK_RESOURCES as $supply) {
            $this->colony()->ensureResource($supply)->setAmount($amount);
        }
        $this->em->flush();
    }

    /** Sonst sammelt sich liegen gebliebene Rückfracht an, bis keine Hinfracht mehr passt. */
    public function test_left_return_cargo_does_not_pile_up_and_is_unloaded_when_there_is_room(): void
    {
        $this->colony()->ensureResource(ResourceType::IRON_BAR)->setAmount(500);
        $this->fillHomeWithBars(20);
        $route = $this->fixed($this->ship(cargo: 90), 400, ResourceType::IRON_BAR, 5000);
        $this->advance(2 * self::TICK);
        self::assertSame(20, $this->reload($route)->getBoundShip()->getCargo()->getResource(ResourceType::IRON_BAR));

        for ($tick = 0; $tick < 30; ++$tick) {
            $this->fillHomeWithBars(0);
            $this->advance(self::TICK);
            self::assertSame(20, $this->reload($route)->getBoundShip()->getCargo()->getResource(ResourceType::IRON_BAR));
        }
        self::assertGreaterThan(4, $this->reload($route)->getTripCounter());

        $this->home()->ensureResource(ResourceType::IRON_BAR)->setAmount(0);
        $this->em->flush();
        $this->advance(2 * self::TICK);
        self::assertGreaterThanOrEqual(20, $this->home()->getResourceAmount(ResourceType::IRON_BAR));
    }

    private function fillHomeWithBars(int $room): void
    {
        $home = $this->home();
        $stock = $home->ensureResource(ResourceType::IRON_BAR);
        $stock->setAmount(max(0, $stock->getAmount() + $home->maxAddableQuantity(ResourceType::IRON_BAR, PHP_INT_MAX, $this->clock->now()) - $room));
        $this->em->flush();
    }

    public function test_return_cargo_left_on_board_is_unloaded_while_the_route_waits_at_the_source(): void
    {
        $route = $this->fixed($this->ship(), 50, ResourceType::IRON_ORE, 20);
        $home = $this->home();
        $route->getBoundShip()->loadResourceCargo(ResourceType::IRON_ORE, 20);
        $home->ensureResource(ResourceType::COAL)->setAmount(0);
        $home->ensureResource(ResourceType::IRON_ORE)->setAmount(100);
        $this->em->flush();

        self::getContainer()->get(TradeRouteProcessor::class)->runTick();

        self::assertSame([TradeRouteLeg::AT_SOURCE, 0], [$route->getCurrentLeg(), $route->getBoundShip()->getCargo()->getTotalUnits()]);
        self::assertSame(120, $home->getResourceAmount(ResourceType::IRON_ORE));
    }

    /** @return iterable<string, array{bool, class-string<\DomainException>}> */
    public static function outOfReach(): iterable
    {
        yield 'kein Hyperantrieb' => [false, InterSystemTravelLockedException::class];
        yield 'außer Sprungweite' => [true, JumpRangeExceededException::class];
    }

    /** @param class-string<\DomainException> $refusal */
    #[DataProvider('outOfReach')]
    public function test_a_target_out_of_reach_is_refused_without_a_trace(bool $ftl, string $refusal): void
    {
        $ship = $this->ship();
        $this->moveColonyFarAway($ftl);
        $before = $this->dump();

        foreach ([
            new CreateFixedRouteCommand($this->playerId, $ship->getId(), $this->homeId, $this->colonyId, [new RouteGood(ResourceType::COAL, 50, 0)]),
            new CreateSingleTripCommand($this->playerId, $ship->getId(), $this->homeId, $this->colonyId, ResourceType::COAL, 50),
        ] as $command) {
            try {
                $this->bus->dispatch($command);
                self::fail('Das Anlegen muss abgelehnt werden');
            } catch (\DomainException $e) {
                self::assertInstanceOf($refusal, $e);
                self::assertNotSame(RefusalText::FALLBACK, self::getContainer()->get(RefusalText::class)->for($e));
            }
        }

        $this->em->flush();
        self::assertSame($before, $this->dump());
        self::assertNull($ship->getFleet());
    }

    public function test_missing_supplies_do_not_prevent_creating_a_route(): void
    {
        $ship = $this->ship();
        foreach (Ship::TANK_RESOURCES as $supply) {
            $this->home()->ensureResource($supply)->setAmount(0);
        }
        $this->em->flush();

        self::assertSame(TradeRouteStatus::ACTIVE, $this->fixed($ship, 50)->getStatus());
    }

    /** @return iterable<string, array{bool, TradeRoutePauseReason}> */
    public static function lostReach(): iterable
    {
        yield 'kein Hyperantrieb' => [false, TradeRoutePauseReason::DRIVE_MISSING];
        yield 'außer Sprungweite' => [true, TradeRoutePauseReason::OUT_OF_RANGE];
    }

    #[DataProvider('lostReach')]
    public function test_a_route_that_can_no_longer_fly_pauses_with_its_reason_and_the_others_go_on(bool $ftl, TradeRoutePauseReason $reason): void
    {
        $second = $this->planetInHomeSystem();
        $stuck = $this->fixed($this->ship(), 50);
        $running = $this->bus->dispatch(new CreateFixedRouteCommand($this->playerId, $this->ship()->getId(), $this->homeId, $second->getId(), [new RouteGood(ResourceType::COAL, 50, 0)]));
        $this->moveColonyFarAway($ftl);

        $this->advance(self::TICK);

        $stuck = $this->reload($stuck);
        self::assertSame([TradeRouteStatus::PAUSED, $reason], [$stuck->getStatus(), $stuck->getPauseReason()]);
        self::assertSame(0, $this->coalAboard($stuck));
        self::assertSame(TradeRouteLeg::GOING_TO_TARGET, $this->reload($running)->getCurrentLeg());
    }

    public function test_an_unexpected_error_pauses_only_its_own_route_and_keeps_the_stock(): void
    {
        $broken = $this->fixed($this->ship(), 50);
        $running = $this->fixed($this->ship(), 50);
        $real = self::getContainer()->get(MoveFleetCommandService::class);
        $failsFor = $broken->getBoundShip()->getFleet()->getId();
        $moveFleet = new readonly class($real, $failsFor) extends MoveFleetCommandService {
            public function __construct(private MoveFleetCommandService $real, private FleetId $failsFor)
            {
            }

            public function planFlight(FleetId $fleetId, PlanetId $targetId, DateTimeImmutable $now, bool $refuel = true): PreparedFlight
            {
                return $this->real->planFlight($fleetId, $targetId, $now, $refuel);
            }

            public function assertReady(PreparedFlight $flight): void
            {
                $this->real->assertReady($flight);
            }

            public function tankDemand(PreparedFlight $flight, ResourceType $type): int
            {
                return $this->real->tankDemand($flight, $type);
            }

            public function launch(PreparedFlight $flight): void
            {
                $flight->fleet->getId()->equals($this->failsFor) ? throw new \RuntimeException('kaputt') : $this->real->launch($flight);
            }
        };
        $container = self::getContainer();
        $processor = new TradeRouteProcessor(
            $this->em, $container->get(TradeRouteRepository::class), $container->get(ClockInterface::class), new StockLedger(), new NullLogger(),
            $container->get(TradeRouteLoadPlanner::class), $container->get(FleetRouteService::class),
            new TradeRouteDepartures(
                $moveFleet, $container->get(PlayerResearchRepository::class), $container->get(RoundTripPlanner::class), $container->get(FleetRouteService::class),
                $container->get(FlightPlanner::class), $container->get(StopoverSupplyService::class), $container->get(DriveService::class),
                $container->get(SolarSystemRepository::class),
            ),
            $container->get(EndTradeRouteService::class),
        );

        $processor->runTick();

        self::assertSame([TradeRouteStatus::PAUSED, TradeRoutePauseReason::ERROR], [$broken->getStatus(), $broken->getPauseReason()]);
        self::assertSame([TradeRouteStatus::ACTIVE, TradeRouteLeg::GOING_TO_TARGET], [$running->getStatus(), $running->getCurrentLeg()]);
        self::assertSame(300, $this->home()->getResourceAmount(ResourceType::COAL));

        // Fortgesetzt fliegt sie mit der schon geladenen Fracht, ohne noch einmal zu laden.
        $this->bus->dispatch(new ResumeRouteCommand($broken->getId()));
        self::getContainer()->get(TradeRouteProcessor::class)->runTick();
        self::assertSame([TradeRouteLeg::GOING_TO_TARGET, 50], [$broken->getCurrentLeg(), $this->coalAboard($broken)]);
        self::assertSame(300, $this->home()->getResourceAmount(ResourceType::COAL));
    }

    public function test_a_lost_target_gets_no_cargo_and_the_fleet_can_fly_home(): void
    {
        $route = $this->fixed($this->ship(), 50);
        $this->advance(self::TICK);
        $this->colony()->setPlayer(null);
        $this->em->flush();

        $this->advance(6 * self::TICK);

        $route = $this->reload($route);
        self::assertSame([TradeRouteStatus::PAUSED, TradeRoutePauseReason::PLANET_LOST], [$route->getStatus(), $route->getPauseReason()]);
        self::assertSame([50, 0], [$this->coalAboard($route), $this->colony()->getResourceAmount(ResourceType::COAL)]);
        $this->bus->dispatch(new CancelRouteCommand($route->getId()));
        $fleet = $route->getBoundShip()->getFleet();
        self::assertNotNull($fleet);
        // Die drei Vorräte des Rückwegs liegen dort nicht: der Tank muss reichen.
        $this->bus->dispatch(new MoveFleetCommand($fleet->getId(), $this->homeId));
        $this->advance(6 * self::TICK);
        self::assertTrue($this->em->find(Ship::class, $route->getBoundShip()->getId())->getPlanet()->getId()->equals($this->homeId));
    }

    public function test_a_lost_source_is_not_emptied(): void
    {
        $route = $this->fixed($this->ship(), 50);
        $source = $this->home();
        $source->setPlayer(null);
        $this->em->flush();

        self::getContainer()->get(TradeRouteProcessor::class)->runTick();

        self::assertSame([TradeRouteStatus::PAUSED, TradeRoutePauseReason::PLANET_LOST], [$route->getStatus(), $route->getPauseReason()]);
        self::assertSame([400, 0], [$source->getResourceAmount(ResourceType::COAL), $this->coalAboard($route)]);
        self::assertNotNull($route->getBoundShip()->getFleet());
    }

    public function test_pausing_by_hand_names_the_player_and_resuming_clears_it(): void
    {
        $route = $this->fixed($this->ship(), 50);

        $this->bus->dispatch(new PauseRouteCommand($route->getId()));
        self::assertSame(TradeRoutePauseReason::PLAYER, $route->getPauseReason());
        $this->advance(3 * self::TICK);
        self::assertSame(TradeRouteLeg::AT_SOURCE, $this->reload($route)->getCurrentLeg());

        $this->bus->dispatch(new ResumeRouteCommand($route->getId()));
        self::assertNull($this->reload($route)->getPauseReason());
    }

    public function test_every_pause_reason_has_its_own_german_text(): void
    {
        $texts = self::getContainer()->get(RefusalText::class);
        $seen = array_map($texts->forPausedRoute(...), [...TradeRoutePauseReason::cases(), null]);

        self::assertSame($seen, array_unique($seen));
        foreach ($seen as $text) {
            self::assertStringEndsWith('.', $text);
        }
    }

    public function test_a_save_without_the_new_columns_still_loads(): void
    {
        $connection = $this->em->getConnection();
        $connection->executeStatement('ALTER TABLE trade_routes DROP COLUMN pause_reason');
        $connection->executeStatement('ALTER TABLE trade_routes DROP COLUMN outbound_delivered');

        self::assertNotNull(self::getContainer()->get(DemoSession::class)->findPlayer());

        $columns = array_column($connection->fetchAllAssociative('PRAGMA table_info(trade_routes)'), 'name');
        self::assertEmpty(array_diff(['pause_reason', 'outbound_delivered'], $columns));
    }

    private function fixed(Ship $ship, int $qty, ?ResourceType $return = null, ?int $returnQty = null): TradeRoute
    {
        return $this->bus->dispatch(new CreateFixedRouteCommand(
            $this->playerId, $ship->getId(), $this->homeId, $this->colonyId, [new RouteGood(ResourceType::COAL, $qty, 0)], $return === null ? [] : [new RouteGood($return, $returnQty, 0)],
        ));
    }

    private function ship(ShipType $type = ShipType::TRANSPORT_SMALL, int $cargo = 1000): Ship
    {
        $ship = new Ship(ShipId::generate(), $type, 0, cargoVolumeCapacity: $cargo);
        $ship->setPlanet($this->home());
        $this->em->persist($ship);
        $this->em->flush();

        return $ship;
    }

    private function planetInHomeSystem(): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        BulkShares::set($planet, [ResourceType::IRON_ORE->value => 50, ResourceType::COAL->value => 50]);
        $this->em->find(Player::class, $this->playerId)->claimPlanet($planet);
        $this->home()->getSolarSystem()->addPlanet($planet);
        $this->em->persist($planet);
        $this->em->flush();

        return $planet;
    }

    private function moveColonyFarAway(bool $ftl): void
    {
        $far = new SolarSystem(SolarSystemId::generate(), 'Fern');
        $far->placeAt(90, 90);
        $far->addPlanet($this->colony());
        $this->em->persist($far);
        if ($ftl) {
            $this->em->persist(PlayerResearch::generate($this->em->find(Player::class, $this->playerId), 'ftl_hyperdrive', 1));
        }
        $this->em->flush();
    }

    private function fillColony(): void
    {
        $colony = $this->colony();
        $stock = $colony->ensureResource(ResourceType::COAL);
        $stock->setAmount($colony->maxAddableQuantity(ResourceType::COAL, PHP_INT_MAX, $this->clock->now()));
        $this->em->flush();
    }

    /** @return list<int> Vorräte der Kolonie ohne Einwohner: nur Tanken könnte sie ändern */
    private function supplies(): array
    {
        return array_map(fn (ResourceType $type): int => $this->colony()->getResourceAmount($type), Ship::TANK_RESOURCES);
    }

    private function coalAboard(TradeRoute $route): int
    {
        return $this->reload($route)->getBoundShip()->getCargo()->getResource(ResourceType::COAL);
    }

    private function home(): Planet
    {
        return $this->em->find(Planet::class, $this->homeId);
    }

    private function colony(): Planet
    {
        return $this->em->find(Planet::class, $this->colonyId);
    }

    /** @return list<TradeRoute> */
    private function routes(): array
    {
        return self::getContainer()->get(TradeRouteRepository::class)->findAll();
    }

    private function reload(TradeRoute $route): TradeRoute
    {
        return $this->em->find(TradeRoute::class, $route->getId());
    }

    private function advance(int $seconds): void
    {
        self::getContainer()->get(TimeAdvanceService::class)->advance($this->playerId, $seconds);
    }
}
