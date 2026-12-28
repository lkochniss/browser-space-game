<?php

declare(strict_types=1);

namespace App\Tests\Trade\Service;

use App\Trade\ValueObject\TradeRouteStatus;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\SolarSystem\Model\SolarSystem;
use App\Trade\Command\ResumeRouteCommand;
use App\Trade\Command\PauseRouteCommand;
use App\Ship\Command\JettisonCargoCommand;
use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Fleet\Command\MoveFleetCommand;
use App\GameState\Service\RefusalText;
use App\Planet\Command\ColonizePlanetCommand;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetType;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Exception\ShipNotReadyException;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Planet\BulkShares;
use App\Tests\Trade\BindsRoutes;
use App\Tick\Service\TimeAdvanceService;
use App\Trade\Command\CancelRouteCommand;
use App\Trade\Command\CreateFixedRouteCommand;
use App\Trade\Command\CreateSingleTripCommand;
use App\Trade\Exception\InvalidTradeRouteException;
use App\Trade\Model\TradeRoute;
use App\Trade\Service\TradeRouteLoadPlanner;
use App\Trade\Service\TradeRouteProcessor;
use App\Trade\ValueObject\RouteGood;
use App\Trade\ValueObject\RouteGoodBlocker;
use App\Trade\ValueObject\TradeRouteLeg;
use App\Trade\ValueObject\TradeRouteRefusal;
use App\Trade\ValueObject\TradeRouteWait;
use App\Trade\ValueObject\TradeRouteWaitReason;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-341: Füllmenge, Mindestbestand, Startgrenze und Wartegründe. Kleiner Transporter mit 200 m³, Start also ab 20 m³.
 */
final class TradeRouteFillTest extends IntegrationTestCase
{
    use BindsRoutes;

    private const TICK = 900;

    private AdjustableClock $clock;
    private CommandBusInterface $bus;
    private PlayerId $playerId;
    private PlanetId $homeId;
    private PlanetId $colonyId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
        $player = self::getContainer()->get(DemoSession::class)->reset();
        $this->playerId = $player->getId();
        $home = $player->getPlanets()->first();
        $this->homeId = $home->getId();
        $this->colonyId = $this->addPlanet()->getId();
        $this->colony()->addBuilding(Building::createNewBuilding(BuildingType::SPACEPORT));
        BulkShares::set($home, [ResourceType::IRON_ORE->value => 50, ResourceType::COAL->value => 40, ResourceType::SILICON->value => 10]);
        BulkShares::set($this->colony(), [ResourceType::IRON_ORE->value => 50, ResourceType::COAL->value => 50]);
        foreach (ResourceType::cases() as $type) {
            $home->ensureResource($type)->setAmount(0);
        }
        foreach (Ship::TANK_RESOURCES as $type) {
            $home->ensureResource($type)->setAmount(500);
            $this->colony()->ensureResource($type)->setAmount(500);
        }
        $this->em->flush();
    }

    // --- AC2 ---------------------------------------------------------------

    public function test_a_route_loads_only_what_the_target_lacks(): void
    {
        $this->stock($this->home(), ResourceType::IRON_BAR, 500);
        $this->stock($this->colony(), ResourceType::IRON_BAR, 60);
        $route = $this->route([new RouteGood(ResourceType::IRON_BAR, 100, 0)]);

        $this->advance();

        self::assertSame(TradeRouteLeg::GOING_TO_TARGET, $this->reload($route)->getCurrentLeg());
        self::assertSame(40, $this->aboard($route, ResourceType::IRON_BAR));
    }

    public function test_a_route_leaves_the_reserve_at_the_source(): void
    {
        $this->stock($this->home(), ResourceType::IRON_BAR, 130);
        $route = $this->route([new RouteGood(ResourceType::IRON_BAR, 1000, 100)]);

        $this->advance();

        self::assertSame(30, $this->aboard($route, ResourceType::IRON_BAR));
        self::assertSame(100, $this->home()->getResourceAmount(ResourceType::IRON_BAR));
    }

    public function test_the_return_cargo_fills_the_source_and_leaves_the_reserve_at_the_target(): void
    {
        $this->stock($this->home(), ResourceType::IRON_BAR, 500);
        $this->stock($this->colony(), ResourceType::COAL, 100);
        $this->stock($this->home(), ResourceType::COAL, 10);
        $route = $this->route([new RouteGood(ResourceType::IRON_BAR, 100, 0)], [new RouteGood(ResourceType::COAL, 60, 70)]);

        $this->advance(2);

        self::assertSame(TradeRouteLeg::GOING_TO_SOURCE, $this->reload($route)->getCurrentLeg());
        self::assertSame(30, $this->aboard($route, ResourceType::COAL));
        self::assertSame(70, $this->colony()->getResourceAmount(ResourceType::COAL));
    }

    public function test_supplies_go_first_whatever_their_place_in_the_list(): void
    {
        $this->stock($this->home(), ResourceType::IRON_BAR, 500);
        $this->stock($this->colony(), ResourceType::WATER, 0);
        $route = $this->route([new RouteGood(ResourceType::IRON_BAR, 500, 0), new RouteGood(ResourceType::WATER, 110, 0)]);

        $this->advance();

        // 110 m³ Wasser, in die übrigen 90 passen 60 Barren zu 1,5 m³.
        self::assertSame([110, 60], [$this->aboard($route, ResourceType::WATER), $this->aboard($route, ResourceType::IRON_BAR)]);
    }

    public function test_supplies_that_do_not_fit_share_the_hold(): void
    {
        $this->colony()->ensureResource(ResourceType::WATER)->setAmount(0);
        $this->colony()->ensureResource(ResourceType::FOOD)->setAmount(0);
        $this->em->flush();
        $route = $this->route([new RouteGood(ResourceType::WATER, 400, 0), new RouteGood(ResourceType::FOOD, 400, 0)]);

        $this->advance();

        // 400 + 480 m³ auf 200 m³: beide in gleichem Verhältnis, der Rundungsrest geht ans Wasser.
        self::assertEqualsWithDelta(90, $this->aboard($route, ResourceType::WATER), 2);
        self::assertEqualsWithDelta(90, $this->aboard($route, ResourceType::FOOD), 2);
    }

    public function test_without_a_spaceport_only_whole_lots_of_five_leave(): void
    {
        $bare = $this->addPlanet();
        $this->stock($this->home(), ResourceType::IRON_ORE, 48);
        $route = $this->route([new RouteGood(ResourceType::IRON_ORE, 500, 0)], target: $bare);

        $this->advance();

        self::assertSame(45, $this->aboard($route, ResourceType::IRON_ORE));
    }

    /** Zielmenge über dem Lager: geladen wird nur, was hineinpasst. */
    public function test_a_target_above_the_storage_does_not_strand_the_ship(): void
    {
        $this->stock($this->home(), ResourceType::COAL, 500);
        $colony = $this->colony();
        $full = $colony->getResourceAmount(ResourceType::COAL) + $colony->maxAddableQuantity(ResourceType::COAL, PHP_INT_MAX, $this->clock->now());
        $this->stock($colony, ResourceType::COAL, $full - 30);
        $route = $this->route([new RouteGood(ResourceType::COAL, 1_000_000, 0)]);

        $this->advance();
        self::assertSame(30, $this->aboard($route, ResourceType::COAL));

        $this->advance(3);
        self::assertSame(TradeRouteLeg::AT_SOURCE, $this->reload($route)->getCurrentLeg());
        self::assertSame(['coal' => RouteGoodBlocker::TARGET_STORAGE_FULL], $this->waiting($route)?->load?->blockers);
    }

    public function test_a_single_trip_still_delivers_its_fixed_quantity(): void
    {
        $this->stock($this->home(), ResourceType::COAL, 5);
        $this->stock($this->colony(), ResourceType::COAL, 100);
        $this->bus->dispatch(new CreateSingleTripCommand($this->playerId, $this->ship()->getId(), $this->homeId, $this->colonyId, ResourceType::COAL, 5));

        $this->advance(2);

        self::assertSame(105, $this->colony()->getResourceAmount(ResourceType::COAL));
    }

    // --- AC3 ---------------------------------------------------------------

    /** @return iterable<string, array{int, bool}> */
    public static function aroundTheMinimum(): iterable
    {
        yield 'unter 20 m³' => [13, false];
        yield 'ab 20 m³' => [14, true];
    }

    #[DataProvider('aroundTheMinimum')]
    public function test_a_route_starts_from_ten_percent_of_the_hold(int $bars, bool $starts): void
    {
        $this->stock($this->home(), ResourceType::IRON_BAR, $bars);
        $route = $this->route([new RouteGood(ResourceType::IRON_BAR, 500, 0)]);

        $this->advance();

        self::assertSame($starts ? TradeRouteLeg::GOING_TO_TARGET : TradeRouteLeg::AT_SOURCE, $this->reload($route)->getCurrentLeg());
        self::assertSame($starts ? null : TradeRouteWaitReason::TOO_LITTLE, $this->waiting($route)?->reason);
        // Eine wartende Route hat nichts geladen.
        self::assertSame($starts ? $bars : 0, $this->aboard($route, ResourceType::IRON_BAR));
    }

    /** @return iterable<string, array{int, bool}> */
    public static function aroundTheNeed(): iterable
    {
        yield 'genau für 96 Ticks' => [0, false];
        yield 'eins darunter' => [-1, true];
    }

    /** Gefragt wird der Planer: ein Tick verschöbe den Bestand der Kolonie. */
    #[DataProvider('aroundTheNeed')]
    public function test_a_scarce_supply_starts_a_small_load(int $offset, bool $starts): void
    {
        $colony = $this->colony();
        $colony->getPopulation()->grow(20);
        $planner = self::getContainer()->get(TradeRouteLoadPlanner::class);
        $need = $planner->supplyNeed($colony, ResourceType::WATER);
        self::assertGreaterThan(100, $need);
        $this->stock($colony, ResourceType::WATER, $need + $offset);
        // Nur 5 m³ fehlen bis zur Zielmenge.
        $route = $this->route([new RouteGood(ResourceType::WATER, $need + $offset + 5, 0), new RouteGood(ResourceType::IRON_BAR, 500, 0)]);

        $load = $planner->plan($route, true, $this->clock->now());

        self::assertSame(['water' => 5], $load->amounts);
        self::assertSame($starts, $load->isWorthTheTrip());
    }

    public function test_a_target_quantity_below_the_minimum_is_still_delivered(): void
    {
        $this->stock($this->home(), ResourceType::CHIP, 50);
        $this->route([new RouteGood(ResourceType::CHIP, 3, 0)]);

        $this->advance(2);

        self::assertSame(3, $this->colony()->getResourceAmount(ResourceType::CHIP));
    }

    // --- Fracht, die nicht von Bord kann ------------------------------------

    /** QA-Fund: Eisenbarren, die nirgends mehr ins Lager passen, hielten den Laderaum besetzt, und das Schiff pendelte leer. */
    public function test_stuck_cargo_never_shuttles_and_the_route_says_why(): void
    {
        $this->stock($this->home(), ResourceType::IRON_BAR, 500);
        $colony = $this->colony();
        $colony->getPopulation()->grow(20);
        $this->stock($colony, ResourceType::WATER, 1000);
        $route = $this->route([new RouteGood(ResourceType::IRON_BAR, 5000, 0), new RouteGood(ResourceType::WATER, 300, 0)]);
        $this->advance();
        self::assertSame(133, $this->aboard($route, ResourceType::IRON_BAR));

        $this->fill($this->home(), ResourceType::IRON_BAR);
        $this->fill($this->colony(), ResourceType::IRON_BAR);
        $this->stock($this->colony(), ResourceType::WATER, 10);
        $this->stock($this->colony(), ResourceType::FOOD, 1500);
        $this->advance(6);
        $trips = $this->reload($route)->getTripCounter();
        $this->advance(10);

        self::assertSame($trips, $this->reload($route)->getTripCounter(), 'keine Leerfahrten');
        $wait = $this->waiting($route);
        self::assertNotNull($wait);
        self::assertStringContainsString('Eisenbarren', self::getContainer()->get(RefusalText::class)->forWaitingRoute($wait));

        // Sobald daheim Platz ist, lädt es ab und holt das Wasser.
        $this->stock($this->home(), ResourceType::IRON_BAR, 0);
        $this->stock($this->home(), ResourceType::WATER, 1000);
        $this->advance(4);
        self::assertGreaterThan(50, $this->colony()->getResourceAmount(ResourceType::WATER));
    }

    /** Dasselbe an der Quelle: dort liegt das Schiff schon mit den Barren. */
    public function test_a_hold_blocked_at_the_source_waits_there(): void
    {
        $this->colony()->getPopulation()->grow(20);
        $this->stock($this->colony(), ResourceType::WATER, 0);
        $ship = $this->ship();
        $ship->getCargo()->loadResource(ResourceType::IRON_BAR, 133);
        $this->fill($this->home(), ResourceType::IRON_BAR);
        $this->fill($this->colony(), ResourceType::IRON_BAR);
        $route = $this->route([new RouteGood(ResourceType::IRON_BAR, 5000, 0), new RouteGood(ResourceType::WATER, 300, 0)], ship: $ship);

        $this->advance(3);

        self::assertSame([TradeRouteLeg::AT_SOURCE, 0], [$this->reload($route)->getCurrentLeg(), $this->reload($route)->getTripCounter()]);
        $wait = $this->waiting($route);
        self::assertSame(TradeRouteWaitReason::HOLD_FULL, $wait?->reason);
        self::assertStringContainsString('133 Eisenbarren', self::getContainer()->get(RefusalText::class)->forWaitingRoute($wait));
    }

    /** Teilweise blockiert: der freie Rest fährt mit dem Knappen. */
    public function test_the_free_rest_of_a_blocked_hold_is_used(): void
    {
        $this->colony()->getPopulation()->grow(20);
        $this->stock($this->colony(), ResourceType::WATER, 0);
        $ship = $this->ship();
        $ship->getCargo()->loadResource(ResourceType::IRON_BAR, 100);
        $this->fill($this->home(), ResourceType::IRON_BAR);
        $this->fill($this->colony(), ResourceType::IRON_BAR);
        $route = $this->route([new RouteGood(ResourceType::IRON_BAR, 5000, 0), new RouteGood(ResourceType::WATER, 300, 0)], ship: $ship);

        $this->advance();

        self::assertSame(TradeRouteLeg::GOING_TO_TARGET, $this->reload($route)->getCurrentLeg());
        self::assertSame([100, 50], [$this->aboard($route, ResourceType::IRON_BAR), $this->aboard($route, ResourceType::WATER)]);
    }

    public function test_surplus_is_unloaded_at_the_source_before_departure(): void
    {
        $this->stock($this->colony(), ResourceType::WATER, 0);
        $this->stock($this->colony(), ResourceType::IRON_BAR, 90);
        $ship = $this->ship();
        $ship->getCargo()->loadResource(ResourceType::IRON_BAR, 133);
        $this->em->flush();
        $route = $this->route([new RouteGood(ResourceType::IRON_BAR, 100, 0), new RouteGood(ResourceType::WATER, 150, 0)], ship: $ship);

        $this->advance();

        self::assertSame([10, 150], [$this->aboard($route, ResourceType::IRON_BAR), $this->aboard($route, ResourceType::WATER)]);
        self::assertSame(123, $this->home()->getResourceAmount(ResourceType::IRON_BAR));
    }

    public function test_foreign_cargo_fills_the_hold(): void
    {
        $this->stock($this->home(), ResourceType::IRON_BAR, 500);
        $ship = $this->ship();
        $ship->getCargo()->loadResource(ResourceType::WATER, 190);
        $this->em->flush();
        $route = $this->route([new RouteGood(ResourceType::IRON_BAR, 500, 0)], ship: $ship);

        $this->advance();

        self::assertSame(TradeRouteLeg::AT_SOURCE, $this->reload($route)->getCurrentLeg());
        $wait = $this->waiting($route);
        self::assertSame(TradeRouteWaitReason::HOLD_FULL, $wait?->reason);
        self::assertStringContainsString('Entlade sie auf der Seite Schiffe', self::getContainer()->get(RefusalText::class)->forWaitingRoute($wait));
    }

    public function test_a_full_storage_on_arrival_is_the_reason_at_the_target(): void
    {
        $this->stock($this->home(), ResourceType::IRON_BAR, 500);
        $route = $this->route([new RouteGood(ResourceType::IRON_BAR, 500, 0)]);
        $this->advance();
        $this->fill($this->colony(), ResourceType::IRON_BAR);

        $this->advance(2);

        self::assertSame(TradeRouteLeg::AT_TARGET, $this->reload($route)->getCurrentLeg());
        self::assertEquals([TradeRouteWaitReason::UNLOAD_STORAGE_FULL, [ResourceType::IRON_BAR]], [$this->waiting($route)?->reason, $this->waiting($route)?->resources]);
    }

    public function test_a_lost_spaceport_is_the_reason_at_the_target(): void
    {
        $this->stock($this->home(), ResourceType::IRON_BAR, 500);
        $route = $this->route([new RouteGood(ResourceType::IRON_BAR, 500, 0)]);
        $this->advance();
        foreach ($this->colony()->getBuildings()->toArray() as $building) {
            if ($building->getType() === BuildingType::SPACEPORT) {
                $this->em->getConnection()->executeStatement("DELETE FROM buildings WHERE type = 'spaceport' AND planet_id = (SELECT target_planet_id FROM trade_routes)");
            }
        }
        $this->em->clear();

        $this->advance(2);

        self::assertEquals([TradeRouteWaitReason::UNLOAD_NEEDS_SPACEPORT, [ResourceType::IRON_BAR]], [$this->waiting($route)?->reason, $this->waiting($route)?->resources]);
    }

    /** Die Hinfracht ist geliefert, am Ziel wartet Rückfracht. */
    public function test_return_cargo_alone_starts_a_trip(): void
    {
        $this->stock($this->colony(), ResourceType::IRON_BAR, 100);
        $this->stock($this->colony(), ResourceType::COAL, 100);
        $route = $this->route([new RouteGood(ResourceType::IRON_BAR, 100, 0)], [new RouteGood(ResourceType::COAL, 60, 0)]);

        $this->advance(3);

        self::assertSame(60, $this->home()->getResourceAmount(ResourceType::COAL));
        // Beide Seiten versorgt: jetzt wartet sie.
        self::assertSame(TradeRouteLeg::AT_SOURCE, $this->reload($route)->getCurrentLeg());
    }

    #[DataProvider('smallTargets')]
    public function test_a_target_below_one_lot_without_a_spaceport_names_the_real_reason(int $target, int $landed): void
    {
        $bare = $this->addPlanet();
        $this->stock($this->home(), ResourceType::IRON_ORE, 100);
        $route = $this->route([new RouteGood(ResourceType::IRON_ORE, $target, 0)], target: $bare);

        $this->advance(3);

        self::assertSame($landed, $this->em->find(Planet::class, $bare->getId())->getResourceAmount(ResourceType::IRON_ORE));
        $wait = $this->waiting($route);
        self::assertSame(TradeRouteWaitReason::NOTHING_TO_LOAD, $wait?->reason);
        self::assertStringContainsString('ganze Fünfer', self::getContainer()->get(RefusalText::class)->forWaitingRoute($wait));
    }

    /** @return iterable<string, array{int, int}> */
    public static function smallTargets(): iterable
    {
        yield 'eins' => [1, 0];
        yield 'vier' => [4, 0];
        // Ein Los kommt an, danach fehlt nur noch eins.
        yield 'fünf' => [5, 4];
    }

    // --- Kein Stillstand ohne Grund ------------------------------------------

    /** @return iterable<string, array{int}> */
    public static function roomsBelowOneLot(): iterable
    {
        foreach ([1, 2, 3] as $room) {
            yield "Platz für $room" => [$room];
        }
    }

    /** QA-Fund: Ohne Raumhafen gehen nur ganze Fünfer ab, 4 kommen an. Auf weniger Platz passiert nichts, und die Seite nannte keinen Grund. */
    #[DataProvider('roomsBelowOneLot')]
    public function test_room_below_one_lot_is_a_reason_at_the_target(int $room): void
    {
        $bareId = $this->addPlanet()->getId();
        $this->stock($this->home(), ResourceType::COAL, 500);
        $route = $this->route([new RouteGood(ResourceType::COAL, 1000, 0)], target: $this->em->find(Planet::class, $bareId));
        $this->advance();
        $this->fill($this->em->find(Planet::class, $bareId), ResourceType::COAL, $room);

        $this->advance(3);

        self::assertSame(TradeRouteLeg::AT_TARGET, $this->reload($route)->getCurrentLeg());
        self::assertEquals([TradeRouteWaitReason::UNLOAD_STORAGE_FULL, [ResourceType::COAL]], [$this->waiting($route)?->reason, $this->waiting($route)?->resources]);
    }

    /** Volles Lager, nur der Verbrauch schafft Platz: es geht voran, aber der Spieler soll wissen, worauf das Schiff wartet. */
    public function test_unloading_in_trickles_names_the_full_storage(): void
    {
        $this->colony()->getPopulation()->grow(20);
        $this->stock($this->home(), ResourceType::WATER, 1000);
        $route = $this->route([new RouteGood(ResourceType::WATER, 1_000_000, 0)]);
        $this->advance();
        $this->fill($this->colony(), ResourceType::WATER);
        $this->advance();
        $before = $this->aboard($route, ResourceType::WATER);

        for ($tick = 0; $tick < 5; ++$tick) {
            $this->advance();
            $wait = $this->waiting($route);
            self::assertSame(TradeRouteWaitReason::UNLOAD_STORAGE_FULL, $wait?->reason);
            self::assertStringContainsString('wartet mit dem Rest an Bord', self::getContainer()->get(RefusalText::class)->forWaitingRoute($wait));
        }
        self::assertLessThan($before, $this->aboard($route, ResourceType::WATER));
    }

    /** @return iterable<string, array{bool, int, bool, string}> */
    public static function standstills(): iterable
    {
        foreach ([true, false] as $spaceport) {
            foreach ([0, 1, 3, 5, 6] as $room) {
                foreach ([true, false] as $isHomeFull) {
                    foreach (['eine', 'zwei', 'Rückfracht', 'Versorger', 'Einzelfahrt'] as $goods) {
                        yield sprintf('%s, Platz %d, Heimat %s, %s', $spaceport ? 'Raumhafen' : 'ohne Raumhafen', $room, $isHomeFull ? 'voll' : 'leer', $goods) => [$spaceport, $room, $isHomeFull, $goods];
                    }
                }
            }
        }
    }

    /** Egal wie: Nennt eine laufende Route keinen Grund, kommt sie mit dem nächsten Tick voran. */
    #[DataProvider('standstills')]
    public function test_a_route_without_progress_always_has_a_reason(bool $spaceport, int $room, bool $isHomeFull, string $goods): void
    {
        $targetId = $spaceport ? $this->colonyId : $this->addPlanet()->getId();
        $target = fn (): Planet => $this->em->find(Planet::class, $targetId);
        $bulk = [ResourceType::COAL, ResourceType::IRON_ORE];
        foreach ($bulk as $type) {
            $this->stock($this->home(), $type, 60);
        }
        $this->stock($target(), ResourceType::SILICON, 200);
        $coal = new RouteGood(ResourceType::COAL, 5000, 0);
        $route = match ($goods) {
            'eine' => $this->route([$coal], target: $target()),
            'zwei' => $this->route([$coal, new RouteGood(ResourceType::IRON_ORE, 5000, 0)], target: $target()),
            'Rückfracht' => $this->route([$coal], [new RouteGood(ResourceType::SILICON, 5000, 0)], target: $target()),
            'Versorger' => $this->route([$coal, new RouteGood(ResourceType::WATER, 300, 0)], target: $target()),
            'Einzelfahrt' => $this->bus->dispatch(new CreateSingleTripCommand($this->playerId, $this->ship()->getId(), $this->homeId, $targetId, ResourceType::COAL, 57)),
        };
        $this->advance();
        self::assertSame(TradeRouteLeg::GOING_TO_TARGET, $this->reload($route)->getCurrentLeg());
        if ($goods === 'Versorger') {
            $target()->getPopulation()->grow(20);
            $this->stock($target(), ResourceType::WATER, 10);
        }

        $state = function () use ($route): array {
            $now = $this->reload($route);

            return [$now->getStatus()->isRunning(), $now->getCurrentLeg()->value, $now->getTripCounter(), $now->getBoundShip()->getCargo()->getResources()];
        };
        $standstills = 0;
        for ($tick = 0; $tick < 14; ++$tick) {
            // Der freie Platz bleibt gleich, bis das Schiff ihn nutzt.
            if ($tick === 0) {
                $this->fill($target(), ResourceType::COAL, $room);
            }
            if ($isHomeFull) {
                $this->fill($this->home(), ResourceType::COAL);
            } else {
                $this->stock($this->home(), ResourceType::COAL, 0);
            }
            $before = $state();
            $wait = $this->waiting($route);
            $this->advance();
            if ($before[0] && $state() === $before) {
                ++$standstills;
                self::assertNotNull($wait, sprintf('Tick %d ohne Fortschritt: %s', $tick, json_encode($before)));
                self::assertNotSame('', self::getContainer()->get(RefusalText::class)->forWaitingRoute($wait));
            }
        }
        self::assertTrue($standstills > 0 || $goods === 'Rückfracht' || $goods === 'Versorger' || !$this->reload($route)->getStatus()->isRunning(), 'der Fall prüft einen Stillstand');
    }

    // --- Wartegründe -------------------------------------------------------

    public function test_a_route_whose_fleet_was_sent_away_says_where_it_must_go(): void
    {
        $route = $this->route([new RouteGood(ResourceType::IRON_BAR, 500, 0)]);
        $other = $this->addPlanet();
        $this->bus->dispatch(new MoveFleetCommand($route->getBoundShip()->getFleet()->getId(), $other->getId()));
        self::assertSame(TradeRouteWaitReason::FLEET_UNDERWAY, $this->waiting($route)?->reason);

        $this->advance(2);

        $wait = $this->waiting($route);
        self::assertSame(TradeRouteWaitReason::FLEET_AWAY, $wait?->reason);
        self::assertStringContainsString('Schick sie auf der Seite Schiffe nach', self::getContainer()->get(RefusalText::class)->forWaitingRoute($wait));
    }

    /** T-350 */
    #[DataProvider('unblockings')]
    public function test_jettisoning_the_blocking_cargo_lets_the_route_go_on_with_the_next_tick(bool $atTarget): void
    {
        $this->stock($this->home(), ResourceType::IRON_BAR, 500);
        if ($atTarget) {
            $route = $this->route([new RouteGood(ResourceType::IRON_BAR, 500, 0)]);
            $this->advance();
            $this->fill($this->colony(), ResourceType::IRON_BAR);
            $this->advance(2);
            self::assertSame(TradeRouteWaitReason::UNLOAD_STORAGE_FULL, $this->waiting($route)?->reason);
        } else {
            $ship = $this->ship();
            $ship->getCargo()->loadResource(ResourceType::WATER, 190);
            $this->em->flush();
            $route = $this->route([new RouteGood(ResourceType::IRON_BAR, 500, 0)], ship: $ship);
            $this->advance(2);
            self::assertSame(TradeRouteWaitReason::HOLD_FULL, $this->waiting($route)?->reason);
        }
        $ship = $this->reload($route)->getBoundShip();
        $type = $atTarget ? ResourceType::IRON_BAR : ResourceType::WATER;
        $stock = [$this->home()->getResourceAmount($type), $this->colony()->getResourceAmount($type)];

        $this->bus->dispatch(new JettisonCargoCommand($this->playerId, $ship->getId(), $type, $ship->getCargo()->getResource($type)));

        self::assertSame($stock, [$this->home()->getResourceAmount($type), $this->colony()->getResourceAmount($type)], 'nichts landet auf einem Planeten');
        $this->advance();
        self::assertSame($atTarget ? TradeRouteLeg::GOING_TO_SOURCE : TradeRouteLeg::GOING_TO_TARGET, $this->reload($route)->getCurrentLeg());
    }

    /** @return iterable<string, array{bool}> */
    public static function unblockings(): iterable
    {
        yield 'voller Laderaum am Start' => [false];
        yield 'volles Lager am Ziel' => [true];
    }

    /** T-341/T-350: fortgesetzt und Ziel unerreichbar: kein Grund, kein Fehler, der Tick pausiert. */
    public function test_a_resumed_route_with_an_unreachable_target_pauses_with_the_next_tick(): void
    {
        $route = $this->route([new RouteGood(ResourceType::IRON_BAR, 500, 0)]);
        $other = $this->addPlanet();
        $this->bus->dispatch(new PauseRouteCommand($route->getId()));
        $this->bus->dispatch(new MoveFleetCommand($route->getBoundShip()->getFleet()->getId(), $other->getId()));
        $this->advance(2);
        $route = $this->reload($route);
        $route->setLeg(TradeRouteLeg::GOING_TO_TARGET);
        $this->bus->dispatch(new ResumeRouteCommand($route->getId()));
        // Die Flotte liegt noch abseits, dann rückt das Ziel außer Reichweite.
        $system = SolarSystem::generate(SolarSystemId::generate());
        $system->placeAt(5000, 5000);
        $system->addPlanet($this->colony());
        $this->em->persist($system);
        $this->em->flush();

        self::assertTrue($this->reload($route)->isResendingFleet());
        self::assertNull(self::getContainer()->get(TradeRouteProcessor::class)->waitingCause($this->reload($route)));
        self::assertNull($this->waiting($route));

        $this->advance();
        self::assertSame(TradeRouteStatus::PAUSED, $this->reload($route)->getStatus());
    }

    public function test_missing_supplies_are_named(): void
    {
        $this->stock($this->home(), ResourceType::IRON_BAR, 500);
        $this->stock($this->home(), ResourceType::OXYGEN, 0);
        $route = $this->route([new RouteGood(ResourceType::IRON_BAR, 500, 0)]);

        self::assertSame(TradeRouteWaitReason::SUPPLIES, $this->waiting($route)?->reason);
    }

    public function test_asking_for_the_reason_changes_nothing(): void
    {
        $this->stock($this->home(), ResourceType::IRON_BAR, 500);
        $route = $this->route([new RouteGood(ResourceType::IRON_BAR, 500, 0)]);

        $this->waiting($route);

        $this->em->getUnitOfWork()->computeChangeSets();
        self::assertSame([], $this->em->getUnitOfWork()->getScheduledEntityUpdates());
    }

    // --- Anlegen -----------------------------------------------------------

    /** @return iterable<string, array{list<RouteGood>, list<RouteGood>, TradeRouteRefusal}> */
    public static function invalidGoods(): iterable
    {
        $bars = new RouteGood(ResourceType::IRON_BAR, 10);
        yield 'keine' => [[], [], TradeRouteRefusal::NO_GOODS];
        yield 'nur Rückfracht' => [[], [$bars], TradeRouteRefusal::NO_GOODS];
        yield 'vier' => [[$bars, new RouteGood(ResourceType::COAL, 1), new RouteGood(ResourceType::WATER, 1), new RouteGood(ResourceType::FOOD, 1)], [], TradeRouteRefusal::TOO_MANY_GOODS];
        yield 'doppelt' => [[$bars, $bars], [], TradeRouteRefusal::DUPLICATE_GOOD];
        yield 'hin und zurück' => [[$bars], [$bars], TradeRouteRefusal::SAME_GOOD_BOTH_WAYS];
        yield 'Zielmenge 0' => [[new RouteGood(ResourceType::COAL, 0)], [], TradeRouteRefusal::INVALID_TARGET];
        yield 'negative Rückfracht' => [[$bars], [new RouteGood(ResourceType::COAL, -5)], TradeRouteRefusal::INVALID_TARGET];
        yield 'negativer Mindestbestand' => [[new RouteGood(ResourceType::COAL, 5, -1)], [], TradeRouteRefusal::INVALID_RESERVE];
    }

    /**
     * @param list<RouteGood> $outbound
     * @param list<RouteGood> $return
     */
    #[DataProvider('invalidGoods')]
    public function test_invalid_goods_are_refused_without_a_trace(array $outbound, array $return, TradeRouteRefusal $expected): void
    {
        $ship = $this->ship();
        try {
            $this->route($outbound, $return, $ship);
            self::fail('angenommen');
        } catch (InvalidTradeRouteException $e) {
            self::assertSame($expected, $e->refusal);
        }
        self::assertNull($ship->getFleet());
        self::assertSame(0, $this->em->getRepository(TradeRoute::class)->count([]));
    }

    public function test_a_single_trip_with_a_negative_quantity_is_refused(): void
    {
        $this->expectException(InvalidTradeRouteException::class);
        $this->bus->dispatch(new CreateSingleTripCommand($this->playerId, $this->ship()->getId(), $this->homeId, $this->colonyId, ResourceType::COAL, -5));
    }

    public function test_a_ship_under_construction_is_refused(): void
    {
        $ship = $this->ship();
        $ship->setFinishedAt($this->clock->now()->modify('+1 hour'));
        $this->em->flush();

        $this->expectException(ShipNotReadyException::class);
        $this->route([new RouteGood(ResourceType::COAL, 5)], ship: $ship);
    }

    public function test_only_transports_run_routes(): void
    {
        $ship = $this->ship(ShipType::SALVAGE);
        try {
            $this->route([new RouteGood(ResourceType::COAL, 5)], ship: $ship);
            self::fail('angenommen');
        } catch (InvalidTradeRouteException $e) {
            self::assertSame(TradeRouteRefusal::NOT_A_TRANSPORT, $e->refusal);
        }
    }

    public function test_the_default_reserve_covers_a_day_of_water_and_food_only(): void
    {
        $need = self::getContainer()->get(TradeRouteLoadPlanner::class)->supplyNeed($this->home(), ResourceType::WATER);
        self::assertGreaterThan(0, $need);

        $goods = $this->route([new RouteGood(ResourceType::WATER, 5), new RouteGood(ResourceType::OXYGEN, 5), new RouteGood(ResourceType::COAL, 5)])->getOutboundGoods();

        self::assertSame([$need, 0, 0], array_map(static fn (RouteGood $good): ?int => $good->reserve, $goods));
    }

    /** T-338: Ohne Atemluft bleibt auch Sauerstoff für einen Tag, sonst erstickt die Quelle an ihrer eigenen Route. */
    public function test_the_default_reserve_covers_oxygen_where_people_breathe_it(): void
    {
        $gasGiant = $this->addPlanet(PlanetType::GAS_GIANT);
        $gasGiant->getPopulation()->grow(100);
        $goods = $this->route(
            [new RouteGood(ResourceType::COAL, 5)],
            [new RouteGood(ResourceType::OXYGEN, 1000)],
            target: $gasGiant,
        )->getReturnGoods();

        self::assertSame(960, $goods[0]->reserve);
    }

    /** T-338: Knapper Sauerstoff macht eine kleine Fahrt so dringend wie knappes Wasser. */
    public function test_a_shortage_of_oxygen_starts_a_small_trip_only_where_people_breathe_it(): void
    {
        foreach ([[PlanetType::GAS_GIANT, true], [PlanetType::OCEAN, false]] as [$type, $starts]) {
            $target = $this->addPlanet($type);
            $target->getPopulation()->grow(20);
            foreach ([ResourceType::WATER, ResourceType::FOOD] as $supply) {
                $this->stock($target, $supply, 1000);
            }
            $target->addBuilding(Building::createNewBuilding(BuildingType::SPACEPORT));
            $this->stock($this->home(), ResourceType::OXYGEN, 30);
            $route = $this->route([new RouteGood(ResourceType::OXYGEN, 1000, 0)], target: $target);

            $this->advance();

            self::assertSame($starts, $this->reload($route)->getCurrentLeg() === TradeRouteLeg::GOING_TO_TARGET, $type->value);
            $this->stock($this->home(), ResourceType::OXYGEN, 0);
        }
    }

    // --- Beendete Route ----------------------------------------------------

    public function test_a_colony_ship_with_an_ended_route_can_still_found_a_colony(): void
    {
        $free = Planet::generatePlanet(PlanetId::generate());
        $this->home()->getSolarSystem()->addPlanet($free);
        $this->em->persist($free);
        $this->home()->getPopulation()->grow(max(0, 100 - $this->home()->getPopulation()->getTotal()));
        foreach ([ResourceType::WATER, ResourceType::FOOD, ResourceType::IRON_ORE, ResourceType::COAL, ResourceType::OXYGEN] as $type) {
            $this->home()->ensureResource($type)->setAmount(5000);
        }
        $ship = $this->ship(ShipType::COLONY_SHIP);
        $route = $this->bindRoute($ship, $this->home(), $this->colony(), new RouteGood(ResourceType::COAL, 5, 0));
        $this->bus->dispatch(new CancelRouteCommand($route->getId()));

        $this->bus->dispatch(new ColonizePlanetCommand($ship->getId(), $free->getId()));
        $this->advance(4);

        self::assertNotNull($this->em->find(Planet::class, $free->getId())->getPlayer());
        self::assertNull($this->em->find(Ship::class, $ship->getId()));
        self::assertSame(0, $this->em->getRepository(TradeRoute::class)->count([]));
    }

    // --- AC5 ---------------------------------------------------------------

    public function test_a_save_with_fixed_quantities_loads_and_keeps_running(): void
    {
        $this->stock($this->home(), ResourceType::COAL, 100);
        $route = $this->route([new RouteGood(ResourceType::COAL, 40, 0)], [new RouteGood(ResourceType::IRON_BAR, 20, 0)]);
        $connection = $this->em->getConnection();
        foreach (['outbound_goods', 'return_goods'] as $column) {
            $connection->executeStatement(sprintf('ALTER TABLE trade_routes DROP COLUMN %s', $column));
        }
        $connection->executeStatement("ALTER TABLE trade_routes ADD COLUMN outbound_resource VARCHAR(64) NOT NULL DEFAULT 'coal'");
        $connection->executeStatement('ALTER TABLE trade_routes ADD COLUMN outbound_qty INTEGER NOT NULL DEFAULT 40');
        $connection->executeStatement('ALTER TABLE trade_routes ADD COLUMN return_resource VARCHAR(64) DEFAULT NULL');
        $connection->executeStatement('ALTER TABLE trade_routes ADD COLUMN return_qty INTEGER DEFAULT NULL');
        $connection->executeStatement("UPDATE trade_routes SET return_resource = 'iron_bar', return_qty = 20");
        $this->em->clear();

        self::assertNotNull(self::getContainer()->get(DemoSession::class)->findPlayer());

        $route = $this->reload($route);
        self::assertEquals([new RouteGood(ResourceType::COAL, 40, 0)], $route->getOutboundGoods());
        self::assertEquals([new RouteGood(ResourceType::IRON_BAR, 20, 0)], $route->getReturnGoods());
        $columns = array_column($connection->fetchAllAssociative('PRAGMA table_info(trade_routes)'), 'name');
        self::assertSame([], array_intersect(['outbound_resource', 'outbound_qty', 'return_resource', 'return_qty'], $columns));

        $this->advance(2);
        self::assertSame(40, $this->colony()->getResourceAmount(ResourceType::COAL));
        // Und neue lassen sich anlegen.
        $this->route([new RouteGood(ResourceType::COAL, 50, 0)]);
        self::assertSame(2, $this->em->getRepository(TradeRoute::class)->count([]));
    }

    // -----------------------------------------------------------------------

    /**
     * @param list<RouteGood> $outbound
     * @param list<RouteGood> $return
     */
    private function route(array $outbound, array $return = [], ?Ship $ship = null, ?Planet $target = null): TradeRoute
    {
        return $this->bus->dispatch(new CreateFixedRouteCommand(
            $this->playerId, ($ship ?? $this->ship())->getId(), $this->homeId, $target?->getId() ?? $this->colonyId, $outbound, $return,
        ));
    }

    private function ship(ShipType $type = ShipType::TRANSPORT_SMALL): Ship
    {
        $ship = new Ship(ShipId::generate(), $type, 0, cargoVolumeCapacity: 200);
        $ship->setPlanet($this->home());
        $this->em->persist($ship);
        $this->em->flush();

        return $ship;
    }

    private function addPlanet(PlanetType $type = PlanetType::TERRAN): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate(), $type);
        BulkShares::set($planet, [ResourceType::IRON_ORE->value => 50, ResourceType::COAL->value => 50]);
        $this->em->find(Player::class, $this->playerId)->claimPlanet($planet);
        $this->home()->getSolarSystem()->addPlanet($planet);
        $this->em->persist($planet);
        $this->em->flush();

        return $planet;
    }

    private function stock(Planet $planet, ResourceType $type, int $amount): void
    {
        $planet->ensureResource($type)->setAmount($amount);
        $this->em->flush();
    }

    /** Füllt das Lager dieser Ware bis auf `$room` Stück. */
    private function fill(Planet $planet, ResourceType $type, int $room = 0): void
    {
        $this->stock($planet, $type, max(0, $planet->getResourceAmount($type) + $planet->maxAddableQuantity($type, PHP_INT_MAX, $this->clock->now()) - $room));
    }

    private function waiting(TradeRoute $route): ?TradeRouteWait
    {
        return self::getContainer()->get(TradeRouteProcessor::class)->waiting($this->reload($route));
    }

    private function aboard(TradeRoute $route, ResourceType $type): int
    {
        return $this->reload($route)->getBoundShip()->getCargo()->getResource($type);
    }

    private function home(): Planet
    {
        return $this->em->find(Planet::class, $this->homeId);
    }

    private function colony(): Planet
    {
        return $this->em->find(Planet::class, $this->colonyId);
    }

    private function reload(TradeRoute $route): TradeRoute
    {
        return $this->em->find(TradeRoute::class, $route->getId());
    }

    private function advance(int $ticks = 1): void
    {
        self::getContainer()->get(TimeAdvanceService::class)->advance($this->playerId, $ticks * self::TICK);
    }
}
