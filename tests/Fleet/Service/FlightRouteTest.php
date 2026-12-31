<?php

declare(strict_types=1);

namespace App\Tests\Fleet\Service;

use App\Tests\Planet\KeepsEmptyColonies;
use App\Trade\Model\TradeRoute;
use App\Trade\Command\CreateSingleTripCommand;
use App\Common\Doctrine\Type\TradeRouteIdType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Fleet\Command\AbortFlightCommand;
use App\Fleet\Command\CreateFleetCommand;
use App\Fleet\Command\MoveFleetCommand;
use App\Fleet\Exception\NoFlightToAbortException;
use App\Fleet\Exception\StopoverSuppliesMissingException;
use App\Fleet\Model\Fleet;
use App\Fleet\Service\FleetArrivalService;
use App\Fleet\Service\FleetRouteService;
use App\Fleet\Service\FlightRouter;
use App\Fleet\Service\MoveFleetCommandService;
use App\Fleet\ValueObject\ColonyFlight;
use App\Fleet\ValueObject\FleetId;
use App\GameState\Service\RefusalText;
use App\Planet\Command\AbortColonyFlightCommand;
use App\Planet\Command\ColonizePlanetCommand;
use App\Planet\Exception\ColonyFlightAlreadyUnderwayException;
use App\Planet\Exception\PlanetCapReachedException;
use App\Planet\Model\Planet;
use App\Planet\Service\ColonizePlanetCommandService;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\StorageTooSmall;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Research\Model\PlayerResearch;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Exception\FlightOutOfRangeException;
use App\Ship\Exception\InsufficientShipSuppliesException;
use App\Ship\Model\Ship;
use App\Ship\Service\ShipTankService;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Planet\BulkShares;
use App\Tick\Service\TimeAdvanceService;
use App\Trade\Command\CreateFixedRouteCommand;
use App\Trade\Command\PauseRouteCommand;
use App\Trade\Command\ResumeRouteCommand;
use App\Trade\Service\TradeRouteProcessor;
use App\Trade\ValueObject\RouteGood;
use App\Trade\ValueObject\TradeRouteLeg;
use App\Trade\ValueObject\TradeRouteStatus;
use DateTimeImmutable;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-307: Flüge mit automatischen Zwischenstopps.
 *
 * Mit Hyperantrieb reicht ein Sprung 2 Schritte. Ein großer Transporter braucht für eine Etappe von 2 Schritten 9600 s und
 * für die Wege zu und von den Rändern (T-333, mittlere Umlaufbahn) je 2000 s: zusammen 13 600 s und 114 Ticks Vorrat. Sein
 * Tank fasst 192, 4 Schritte am Stück brauchen 194.
 */
final class FlightRouteTest extends IntegrationTestCase
{
    use KeepsEmptyColonies;
    private const LEG = 13_600;

    private CommandBusInterface $bus;
    private AdjustableClock $clock;
    /** @var array<string, SolarSystem> */
    private array $systems = [];
    private Player $player;
    private Planet $home;

    protected function setUp(): void
    {
        parent::setUp();
        self::keepEmptyColonies();
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->player = new Player(PlayerId::generate());
        $this->em->persist($this->player);
        $this->home = $this->planet(0, $this->player);
        $this->supply($this->home);
        (new StockLedger())->growPopulation($this->home, 100);
        $this->research('ftl_hyperdrive');
    }

    // --- AC 1 ---------------------------------------------------------------------------------

    public function test_a_fleet_flies_over_two_own_planets_without_further_action(): void
    {
        [$a, $b, $target] = $this->chain();
        $ship = $this->ship(ShipType::TRANSPORT_LARGE);
        $fleet = $this->fleet($ship);
        $start = $this->clock->now();

        $this->move($fleet, $target);

        self::assertSame([$a, $target, 1, 3], $this->legState($fleet));
        $this->arriveLeg($fleet);
        self::assertSame([$b, $target, 2, 3], $this->legState($fleet));
        self::assertSame($a, $fleet->getOriginPlanet());
        $this->arriveLeg($fleet);
        self::assertSame([$target, $target, 3, 3], $this->legState($fleet));
        self::assertFalse($fleet->isFlyingToStopover());
        $this->arriveLeg($fleet);

        self::assertTrue($fleet->isDocked());
        self::assertSame($target, $ship->getPlanet());
        self::assertNull($fleet->getRouteDestination());
        self::assertSame(3 * self::LEG, $this->clock->now()->getTimestamp() - $start->getTimestamp());
    }

    public function test_a_single_time_jump_flies_all_legs_from_the_arrival_times(): void
    {
        [, , $target] = $this->chain();
        $ship = $this->ship(ShipType::TRANSPORT_LARGE);
        $fleet = $this->fleet($ship);
        $start = $this->clock->now();
        $this->move($fleet, $target);

        // Eine Sekunde nach dem Ende der dritten Etappe: startete jede Etappe erst "jetzt", wäre sie noch unterwegs.
        $now = $start->modify(sprintf('+%d seconds', 3 * self::LEG + 1));
        $arrived = self::getContainer()->get(FleetArrivalService::class)->resolveArrivedFleets($now);

        self::assertSame(1, $arrived, 'Zwischenstopps zählen nicht');
        self::assertTrue($fleet->isDocked());
        self::assertSame($target, $ship->getPlanet());
        self::assertEquals($start->modify(sprintf('+%d seconds', 3 * self::LEG)), $fleet->getArrivedAt());
    }

    public function test_one_time_advance_of_the_player_is_enough(): void
    {
        [, , $target] = $this->chain();
        $ship = $this->ship(ShipType::TRANSPORT_LARGE);
        $fleet = $this->fleet($ship);
        $this->move($fleet, $target);
        [$shipId, $targetId] = [$ship->getId(), $target->getId()];

        self::getContainer()->get(TimeAdvanceService::class)->advance($this->player->getId(), 3 * self::LEG + 900);

        $this->em->clear();
        self::assertTrue($this->em->find(Ship::class, $shipId)->getPlanet()?->getId()->equals($targetId));
    }

    public function test_a_colony_ship_founds_the_colony_behind_two_stopovers(): void
    {
        $a = $this->planet(2, $this->player);
        $b = $this->planet(4, $this->player);
        $this->supply($a);
        $this->supply($b);
        $target = $this->planet(6);
        $ship = $this->ship(ShipType::COLONY_SHIP);
        $preview = self::getContainer()->get(ColonizePlanetCommandService::class)->preview($ship->getId(), $target->getId());
        self::assertSame([[$a, $b], null], [$preview->stops, $preview->blocker]);

        $fleet = $this->colonize($ship, $target);
        self::assertSame([$a, $target, 1, 3], $this->legState($fleet));
        $targetId = $target->getId();
        self::getContainer()->get(TimeAdvanceService::class)->advance($this->player->getId(), 3 * 87_428 + 900);

        $this->em->clear();
        self::assertEquals($this->player->getId(), $this->em->find(Planet::class, $targetId)->getPlayer()?->getId());
    }

    // --- AC 2 ---------------------------------------------------------------------------------

    public function test_the_tank_is_refilled_at_each_stop_and_the_fleet_waits_where_stock_is_missing(): void
    {
        [$a, $b, $target] = $this->chain();
        $this->tankStock($this->home, 130);
        $this->tankStock($a, 120);
        $this->tankStock($b, 0);
        $ship = $this->ship(ShipType::TRANSPORT_LARGE);
        $fleet = $this->fleet($ship);

        $this->move($fleet, $target);
        self::assertSame([130, 0], [$ship->getTankTicks(), $this->home->getResourceAmount(ResourceType::WATER)]);

        $this->arriveLeg($fleet);
        // 16 Rest + 120 aus A
        self::assertSame([136, 0], [$ship->getTankTicks(), $a->getResourceAmount(ResourceType::WATER)]);

        $this->arriveLeg($fleet);
        self::assertTrue($fleet->isWaitingAtStopover());
        self::assertSame($b, $ship->getPlanet());
        self::assertSame(22, $ship->getTankTicks());
        self::assertStringContainsString('water', (string) $this->reason($fleet));

        // Fast ein Tag ohne Vorrat (danach T-358): Schiff, Tank und Flotte bleiben.
        $fleetId = $fleet->getId();
        $shipId = $ship->getId();
        self::getContainer()->get(TimeAdvanceService::class)->advance($this->player->getId(), 80_000);
        $this->em->clear();
        $fleet = $this->em->find(Fleet::class, $fleetId);
        $ship = $this->em->find(Ship::class, $shipId);
        self::assertTrue($fleet->isWaitingAtStopover());
        self::assertSame([1, 22], [$fleet->getShips()->count(), $ship->getTankTicks()]);
    }

    /** Es fehlen genau 92 Sauerstoff: mit 91 wird gewartet, mit 92 geht es von selbst weiter. */
    public function test_a_waiting_fleet_leaves_by_itself_once_the_last_missing_unit_is_there(): void
    {
        [, $b, $target, $ship, $fleet] = $this->waitingAtSecondStop();
        $this->tankStock($b, 92);
        $this->set($b, ResourceType::OXYGEN, 91);
        $this->resolve();
        self::assertTrue($fleet->isWaitingAtStopover());
        $reason = (string) $this->reason($fleet);
        self::assertStringContainsString('oxygen', $reason);
        self::assertStringNotContainsString('water', $reason);

        $this->set($b, ResourceType::OXYGEN, 92);
        self::assertNull($this->reason($fleet));
        $this->clock->advanceSeconds(900);
        $this->resolve();

        self::assertSame([$target, $target, 3, 3], $this->legState($fleet));
        self::assertEquals($this->clock->now(), $fleet->getDepartedAt());
        self::assertSame(114, $ship->getTankTicks());
        $this->arriveLeg($fleet);
        self::assertSame($target, $ship->getPlanet());
    }

    /** 78 Ticks sind bei A noch im Tank, das reicht 1 Schritt weit zu einer Kolonie, die es beim Start noch nicht gab. */
    public function test_a_lost_stopover_is_passed_when_the_tank_reaches_further(): void
    {
        [$a, $b] = [$this->planet(2, $this->player), $this->planet(4, $this->player)];
        $this->supply($a);
        $ship = $this->ship(ShipType::TRANSPORT_LARGE);
        $fleet = $this->fleet($ship);
        $this->move($fleet, $b);
        $this->lose($a);
        $new = $this->planet(3, $this->player);
        $this->supply($new);

        $this->arriveLeg($fleet);

        self::assertSame([$new, $b, 2, 3], $this->legState($fleet));
        $this->arriveLeg($fleet);
        self::assertSame([$b, $b, 3, 3], $this->legState($fleet));
        $this->arriveLeg($fleet);
        self::assertSame($b, $ship->getPlanet());
    }

    /**
     * Zurück (2 Schritte) und Ziel (2 Schritte) sind weiter als die Kolonie daneben (1 Schritt). Über sie führt keine
     * Route: ihre innerste Umlaufbahn macht den Weg länger.
     */
    public function test_from_a_lost_stopover_with_a_short_tank_the_fleet_goes_to_the_nearest_own_planet(): void
    {
        $near = $this->planet(1, $this->player);
        $near->setOrbit(1);
        $a = $this->planet(2, $this->player);
        $target = $this->planet(4, $this->player);
        $this->tankStock($this->home, 130);
        $this->tankStock($a, 500);
        $ship = $this->ship(ShipType::TRANSPORT_LARGE);
        $fleet = $this->fleet($ship);
        $this->move($fleet, $target);
        self::assertSame($a, $fleet->getTargetPlanet());
        $this->lose($a);

        $this->arriveLeg($fleet);

        self::assertTrue($fleet->isInTransit(), 'sitzt nicht am verlorenen Planeten fest');
        self::assertSame($near, $fleet->getTargetPlanet());
        self::assertNull($fleet->getRouteDestination());
        $this->arriveLeg($fleet);
        self::assertSame($near, $ship->getPlanet());
    }

    // --- AC 3 ---------------------------------------------------------------------------------

    /**
     * Warp: Tank 288, das sind höchstens 8 Schritte je Etappe. Umweg über (6,8): 1 Stopp, 16 Schritte. Gerade über (3,0) und (9,0):
     * 2 Stopps, 12 Schritte. "Wenigste Stopps zuerst" nähme den Umweg.
     */
    public function test_the_faster_route_wins_over_the_one_with_fewer_stops(): void
    {
        $this->research('ftl_warp');
        $this->planet(6, $this->player, 8);
        $first = $this->planet(3, $this->player);
        $second = $this->planet(9, $this->player);
        $target = $this->planet(12, $this->player);
        // Ein Sprung reicht 4 Schritte, dazwischen liegen Systeme ohne eigene Planeten.
        $this->planet(6);
        $this->planet(3, null, 4);
        $this->planet(9, null, 4);
        $fleet = $this->fleet($this->ship(ShipType::TRANSPORT_LARGE));

        $route = $this->preview($fleet, $target);

        self::assertSame([$first, $second], $route->stops());
        // 12 Schritte zu 48 min, Tempo 0,6, Warp 1,3, dazu sechsmal 2000 s zu oder von einem Rand
        self::assertSame(56_308, $route->seconds());
    }

    /** 10 Schritte: über (5) ein Stopp, über (1), (5), (9) bis zu drei. Jeder Stopp kostet die Wege vom und zum Rand. */
    public function test_a_route_has_no_more_stops_than_needed(): void
    {
        $this->research('ftl_warp');
        $this->planet(1, $this->player);
        $middle = $this->planet(5, $this->player);
        $this->planet(9, $this->player);
        $target = $this->planet(10, $this->player);
        $fleet = $this->fleet($this->ship(ShipType::TRANSPORT_LARGE));

        self::assertSame([$middle], $this->preview($fleet, $target)->stops());
    }

    /** Tempo 0,7 mit Warp: 4 Schritte sind 12 659 s, die Wege zum und vom Rand je 1714 s. */
    public function test_own_planets_on_the_way_are_no_stops_when_the_tank_reaches_the_target(): void
    {
        $this->research('ftl_warp');
        $this->planet(1, $this->player);
        $this->planet(2, $this->player);
        $this->planet(3, $this->player);
        $target = $this->planet(4);
        $ship = $this->ship(ShipType::COLONY_SHIP);

        $preview = self::getContainer()->get(ColonizePlanetCommandService::class)->preview($ship->getId(), $target->getId());

        self::assertNull($preview->blocker);
        self::assertSame([[], 16_088], [$preview->stops, $preview->durationSeconds]);
    }

    // --- AC 4 (Vorschau und Wartegrund, Konsole: RouteConsoleTest) ----------------------------

    public function test_the_preview_names_stops_duration_and_consumption_without_changing_anything(): void
    {
        [$a, $b, $target] = $this->chain();
        $ship = $this->ship(ShipType::TRANSPORT_LARGE);
        $fleet = $this->fleet($ship);
        $stock = $this->stock($this->home);

        $route = $this->preview($fleet, $target);

        self::assertSame([$a, $b], $route->stops());
        self::assertSame([3 * self::LEG, 48, 342], [$route->seconds(), $route->ticks(), $route->supplies()]);
        self::assertTrue($fleet->isDocked());
        self::assertNull($fleet->getRouteDestination());
        self::assertSame([$stock, 0, $this->home], [$this->stock($this->home), $ship->getTankTicks(), $ship->getPlanet()]);
    }

    public function test_only_a_waiting_fleet_has_a_waiting_reason(): void
    {
        [, , $target] = $this->chain();
        $fleet = $this->fleet($this->ship(ShipType::TRANSPORT_LARGE));
        self::assertNull($this->reason($fleet));

        $this->move($fleet, $target);

        self::assertNull($this->reason($fleet));
    }

    // --- AC 5 ---------------------------------------------------------------------------------

    /** @return iterable<string, array{int, bool}> Sekunden seit dem Start der Etappe, kehrt um */
    public static function abortTimes(): iterable
    {
        yield 'kurz nach dem Start' => [1350, true];
        yield 'kurz vor dem Stopp' => [8000, false];
    }

    #[DataProvider('abortTimes')]
    public function test_an_aborted_flight_ends_at_the_nearer_own_planet_of_the_leg(int $after, bool $back): void
    {
        [$a, , $target] = $this->chain();
        $ship = $this->ship(ShipType::TRANSPORT_LARGE);
        $fleet = $this->fleet($ship);
        $this->move($fleet, $target);
        $this->clock->advanceSeconds($after);

        $this->abort($fleet);

        $end = $back ? $this->home : $a;
        self::assertNull($fleet->getRouteDestination());
        self::assertSame($end, $fleet->getTargetPlanet());
        self::assertSame($back ? $after : self::LEG - $after, $fleet->getArrivedAt()->getTimestamp() - $this->clock->now()->getTimestamp());
        $this->arriveLeg($fleet);
        self::assertSame($end, $ship->getPlanet());
        // 192 im Tank; umkehren kostet je Weg 12 (1350 von 13 600 s, aufgerundet), weiter die ganze Etappe.
        self::assertSame($back ? 168 : 78, $ship->getTankTicks());
        $this->clock->advanceSeconds(7 * 86_400);
        $this->resolve();
        self::assertTrue($fleet->isDocked(), 'kein Weiterflug');
        self::assertSame($end, $ship->getPlanet());
    }

    /** @return iterable<string, array{int, bool}> Sekunden, Start der Etappe verloren (sonst ihr Ziel) */
    public static function abortWithOneEnd(): iterable
    {
        yield 'Ziel der Etappe verloren, spät' => [8000, false];
        yield 'Start der Etappe verloren, früh' => [1350, true];
    }

    #[DataProvider('abortWithOneEnd')]
    public function test_abort_only_uses_an_own_end_of_the_leg(int $after, bool $originLost): void
    {
        [$a, , $target] = $this->chain();
        $fleet = $this->fleet($this->ship(ShipType::TRANSPORT_LARGE));
        $this->move($fleet, $target);
        $this->clock->advanceSeconds($after);
        $this->lose($originLost ? $this->home : $a);

        $this->abort($fleet);

        self::assertSame($originLost ? $a : $this->home, $fleet->getTargetPlanet());
    }

    public function test_abort_is_rejected_without_a_change_when_neither_end_of_the_leg_is_own(): void
    {
        [$a, , $target] = $this->chain();
        $fleet = $this->fleet($this->ship(ShipType::TRANSPORT_LARGE));
        $this->move($fleet, $target);
        $this->clock->advanceSeconds(1350);
        $this->lose($this->home);
        $this->lose($a);

        $this->assertNoAbort($this->player, $fleet);
    }

    public function test_a_waiting_fleet_stays_where_it_is_after_the_abort_and_pays_nothing(): void
    {
        [, $b, , $ship, $fleet] = $this->waitingAtSecondStop();

        $this->abort($fleet);

        self::assertNull($fleet->getRouteDestination());
        self::assertTrue($fleet->isDocked());
        self::assertSame([$b, 22], [$ship->getPlanet(), $ship->getTankTicks()]);
        $this->supply($b);
        $this->resolve();
        self::assertTrue($fleet->isDocked(), 'Vorrat löst keinen Weiterflug mehr aus');
    }

    public function test_abort_rejects_foreign_unknown_direct_and_finished_flights(): void
    {
        [$a, , $target] = $this->chain();
        $stranger = new Player(PlayerId::generate());
        $this->em->persist($stranger);
        $this->em->flush();
        $fleet = $this->fleet($this->ship(ShipType::TRANSPORT_LARGE));
        $this->move($fleet, $target);

        $this->assertNoAbort($stranger, $fleet);
        try {
            $this->bus->dispatch(new AbortFlightCommand($this->player->getId(), FleetId::generate()));
            self::fail('unbekannte Flotte');
        } catch (NoFlightToAbortException) {
        }
        $this->clock->reset($fleet->getArrivedAt());
        $this->assertNoAbort($this->player, $fleet);

        $direct = $this->fleet($this->ship(ShipType::TRANSPORT_LARGE));
        $this->move($direct, $a);
        $this->assertNoAbort($this->player, $direct);
    }

    public function test_a_colony_ship_cannot_be_aborted_with_the_fleet_command(): void
    {
        $this->supply($this->planet(2, $this->player));
        $fleet = $this->colonize($this->ship(ShipType::COLONY_SHIP), $this->planet(4));
        self::assertNotNull($fleet->getRouteDestination());

        $this->assertNoAbort($this->player, $fleet);
    }

    #[DataProvider('abortTimes')]
    public function test_an_aborted_colony_flight_ends_at_the_nearer_own_planet_of_the_leg(int $after, bool $back): void
    {
        $a = $this->planet(2, $this->player);
        $this->supply($a);
        $target = $this->planet(4);
        $ship = $this->ship(ShipType::COLONY_SHIP);
        $fleet = $this->colonize($ship, $target);
        $this->clock->advanceSeconds($after);

        $this->bus->dispatch(new AbortColonyFlightCommand($this->player->getId(), $fleet->getId()));

        $end = $back ? $this->home : $a;
        self::assertSame([ColonyFlight::RETURNING, $end], [$fleet->getColonyFlight(), $fleet->getTargetPlanet()]);
        self::assertNull($fleet->getRouteDestination());
        $this->arriveLeg($fleet);
        self::assertSame($end, $ship->getPlanet());
        self::assertNull($ship->getFleet());
        self::assertNull($target->getPlayer());
    }

    public function test_aborting_a_waiting_colony_ship_leaves_it_at_the_stopover(): void
    {
        [$ship, $fleet, $a, $target] = $this->waitingColonyShip();
        // Platz im Wassertank, damit die Vorräte zurückpassen.
        $this->set($a, ResourceType::WATER, 80);
        $water = $a->getResourceAmount(ResourceType::WATER);
        $aboard = $ship->getColonySupply(ResourceType::WATER);
        self::assertGreaterThan(0, $aboard);
        $fleetId = $fleet->getId();

        $this->bus->dispatch(new AbortColonyFlightCommand($this->player->getId(), $fleetId));

        self::assertSame($a, $ship->getPlanet());
        self::assertNull($ship->getFleet());
        self::assertNull($this->em->find(Fleet::class, $fleetId));
        self::assertSame($water + $aboard, $a->getResourceAmount(ResourceType::WATER));
        self::assertNull($target->getPlayer());
    }

    // --- AC 6 ---------------------------------------------------------------------------------

    /** (4) ist frei und damit kein Stopp: von A (2) zum Ziel (6) sind es 4 Schritte, zu weit für jeden Tank. */
    public function test_without_a_feasible_route_the_flight_is_rejected_and_nothing_changes(): void
    {
        $a = $this->planet(2, $this->player);
        $this->supply($a);
        $this->planet(4);
        $ownTarget = $this->planet(6, $this->player);
        $freeTarget = $this->planet(6);
        $ship = $this->ship(ShipType::TRANSPORT_LARGE);
        $fleet = $this->fleet($ship);
        $colonyShip = $this->ship(ShipType::COLONY_SHIP);
        $state = fn (): array => [$this->stock($this->home), $this->stock($a), $ship->getTankTicks(), $ship->getPlanet(),
            $fleet->isDocked(), $fleet->getRouteDestination(), $colonyShip->getPlanet(), $colonyShip->getTankTicks(),
            $colonyShip->getColonySupplies(), $colonyShip->getFleet()];
        $before = $state();

        foreach ([fn () => $this->preview($fleet, $ownTarget), fn () => $this->move($fleet, $ownTarget),
            fn () => $this->colonize($colonyShip, $freeTarget)] as $attempt) {
            try {
                $attempt();
                self::fail('keine Route');
            } catch (FlightOutOfRangeException) {
            }
            $this->em->flush();
            self::assertSame($before, $state());
        }
    }

    // --- Randfälle ----------------------------------------------------------------------------

    public function test_a_waiting_colony_ship_counts_for_target_and_planet_limit(): void
    {
        [, , $a, $target] = $this->waitingColonyShip();
        $this->supply($this->home);
        $second = $this->ship(ShipType::COLONY_SHIP);
        try {
            $this->colonize($second, $target);
            self::fail('Ziel schon vergeben');
        } catch (ColonyFlightAlreadyUnderwayException) {
        }
        // Heimat, A und 2 weitere = 4, dazu das wartende Schiff.
        $this->planet(0, $this->player);
        $this->planet(0, $this->player);

        $this->expectException(PlanetCapReachedException::class);
        $this->colonize($second, $this->planet(0));
    }

    public function test_a_colony_ship_that_waited_turns_back_when_the_limit_is_full_on_arrival(): void
    {
        [$ship, $fleet, $a, $target] = $this->waitingColonyShip();
        for ($i = 0; $i < 3; $i++) {
            $this->planet(0, $this->player);
        }
        $this->supply($a);
        $this->resolve();
        self::assertTrue($fleet->isInTransit());

        $this->arriveLeg($fleet);

        self::assertNull($target->getPlayer());
        self::assertSame([ColonyFlight::RETURNING, $a], [$fleet->getColonyFlight(), $fleet->getTargetPlanet()]);
        $this->arriveLeg($fleet);
        self::assertSame($a, $ship->getPlanet());
    }

    /** @return iterable<string, array{bool}> */
    public static function tradeAbort(): iterable
    {
        yield 'Flug läuft durch' => [false];
        yield 'abgebrochen' => [true];
    }

    #[DataProvider('tradeAbort')]
    public function test_a_trade_route_pauses_only_when_its_flight_is_aborted(bool $abort): void
    {
        $a = $this->planet(2, $this->player);
        $target = $this->planet(4, $this->player);
        $this->supply($a);
        $this->supply($target);
        $this->set($target, ResourceType::COAL, 0);
        $ship = $this->ship(ShipType::TRANSPORT_LARGE);
        $route = $this->bus->dispatch(new CreateFixedRouteCommand(
            $this->player->getId(), $ship->getId(), $this->home->getId(), $target->getId(), [new RouteGood(ResourceType::COAL, 10, 0)],
        ));
        $processor = self::getContainer()->get(TradeRouteProcessor::class);
        $processor->runTick();
        $fleet = $ship->getFleet();
        self::assertSame($a, $fleet->getTargetPlanet());

        if ($abort) {
            $this->clock->advanceSeconds(8000);
            $this->abort($fleet);
        }
        $this->arriveLeg($fleet);
        $processor->runTick();

        self::assertSame(TradeRouteLeg::GOING_TO_TARGET, $route->getCurrentLeg());
        if ($abort) {
            self::assertSame(TradeRouteStatus::PAUSED, $route->getStatus());

            return;
        }
        self::assertSame(TradeRouteStatus::ACTIVE, $route->getStatus());
        $this->arriveLeg($fleet);
        $processor->runTick();
        self::assertSame(TradeRouteStatus::ACTIVE, $route->getStatus());
        self::assertNotSame(TradeRouteLeg::GOING_TO_TARGET, $route->getCurrentLeg());
    }

    /** @return iterable<string, array{int, bool}> Sekunden bis zum Abbruch, Fortsetzen noch während des abgebrochenen Flugs */
    public static function resumeAfterAbort(): iterable
    {
        yield 'umgekehrt, noch unterwegs' => [1350, true];
        yield 'bis zum Stopp, noch unterwegs' => [8000, true];
        yield 'umgekehrt und gelandet' => [1350, false];
        yield 'am Stopp gelandet' => [8000, false];
    }

    /** T-312 */
    #[DataProvider('resumeAfterAbort')]
    public function test_a_resumed_trade_route_reaches_its_target_after_an_aborted_flight(int $after, bool $inFlight): void
    {
        $a = $this->planet(2, $this->player);
        $target = $this->planet(4, $this->player);
        $this->supply($a);
        $this->supply($target);
        $this->set($target, ResourceType::COAL, 0);
        $ship = $this->ship(ShipType::TRANSPORT_LARGE);
        $route = $this->bus->dispatch(new CreateFixedRouteCommand(
            $this->player->getId(), $ship->getId(), $this->home->getId(), $target->getId(), [new RouteGood(ResourceType::COAL, 10, 0)],
        ));
        $processor = self::getContainer()->get(TradeRouteProcessor::class);
        $processor->runTick();
        $fleet = $ship->getFleet();
        self::assertSame($a, $fleet->getTargetPlanet());
        $this->clock->advanceSeconds($after);
        $this->abort($fleet);
        $end = $fleet->getTargetPlanet();
        if ($inFlight) {
            // Sonst pausiert die Route erst nach der Landung.
            $this->bus->dispatch(new PauseRouteCommand($route->getId()));
        } else {
            $this->arriveLeg($fleet);
            $processor->runTick();
            self::assertSame(TradeRouteStatus::PAUSED, $route->getStatus());
        }

        $this->bus->dispatch(new ResumeRouteCommand($route->getId()));

        if ($inFlight) {
            $processor->runTick();
            self::assertSame([TradeRouteStatus::ACTIVE, true], [$route->getStatus(), $route->isResendingFleet()]);
            self::assertSame($end, $fleet->getDestination());
            $this->arriveLeg($fleet);
        }
        $processor->runTick();

        self::assertTrue($fleet->isInTransit());
        self::assertSame($target, $fleet->getDestination());
        self::assertSame(
            [TradeRouteStatus::ACTIVE, TradeRouteLeg::GOING_TO_TARGET, false],
            [$route->getStatus(), $route->getCurrentLeg(), $route->isResendingFleet()],
        );
        // Die Fracht ist noch an Bord und wurde nicht ein zweites Mal geladen.
        self::assertSame(
            [10, 90, 0],
            [$ship->getCargo()->getResource(ResourceType::COAL), $this->home->getResourceAmount(ResourceType::COAL), $target->getResourceAmount(ResourceType::COAL)],
        );

        while ($fleet->isInTransit() && $ship->getPlanet() !== $target) {
            $this->arriveLeg($fleet);
        }
        $processor->runTick();

        // T-331: Ohne Raumhafen kommen von 10 nur 8 an.
        self::assertSame([0, 8], [$ship->getCargo()->getResource(ResourceType::COAL), $target->getResourceAmount(ResourceType::COAL)]);
    }

    /** T-312: Wie bei jeder neuen Spalte: ein vorhandener Spielstand der Demo wird nachgerüstet, nicht verworfen. */
    public function test_a_save_without_the_resend_column_still_loads(): void
    {
        $this->em->getConnection()->executeStatement('ALTER TABLE trade_routes DROP COLUMN resend_fleet');

        self::assertNotNull(self::getContainer()->get(DemoSession::class)->findPlayer());
    }

    /** T-240: Gleiches für die Spalte der Einzelfahrt. */
    public function test_a_save_without_the_single_trip_column_still_loads(): void
    {
        $this->em->getConnection()->executeStatement('ALTER TABLE trade_routes DROP COLUMN single_trip');

        self::assertNotNull(self::getContainer()->get(DemoSession::class)->findPlayer());
        self::assertContains('single_trip', array_column(
            $this->em->getConnection()->fetchAllAssociative('PRAGMA table_info(trade_routes)'), 'name',
        ));
    }

    /** T-240: Die laufende Einzelfahrt eines alten Spielstands bleibt eine, die Dauerroute wird keine. */
    public function test_upgrading_a_save_marks_running_single_trips(): void
    {
        $target = $this->planet(2, $this->player);
        $this->set($this->home, ResourceType::IRON_ORE, 100);
        $bus = self::getContainer()->get(CommandBusInterface::class);
        $single = $bus->dispatch(new CreateSingleTripCommand(
            $this->player->getId(), $this->ship(ShipType::TRANSPORT_LARGE)->getId(), $this->home->getId(), $target->getId(), ResourceType::IRON_ORE, 10,
        ));
        $fixed = $bus->dispatch(new CreateFixedRouteCommand(
            $this->player->getId(), $this->ship(ShipType::TRANSPORT_LARGE)->getId(), $this->home->getId(), $target->getId(), [new RouteGood(ResourceType::IRON_ORE, 10, 0)],
        ));
        $connection = $this->em->getConnection();
        $connection->executeStatement('ALTER TABLE trade_routes DROP COLUMN single_trip');

        self::getContainer()->get(DemoSession::class)->findPlayer();

        $flag = fn (TradeRoute $route): int => (int) $connection->fetchOne(
            'SELECT single_trip FROM trade_routes WHERE id = ?', [$route->getId()], [TradeRouteIdType::NAME],
        );
        self::assertSame([1, 0], [$flag($single), $flag($fixed)]);
    }

    public function test_a_save_without_the_route_columns_is_upgraded_and_its_flight_still_arrives(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $target = $this->planet(2, $this->player);
        $ship = $this->ship(ShipType::TRANSPORT_LARGE);
        $fleet = $this->fleet($ship);
        $this->move($fleet, $target);
        [$shipId, $targetId, $arrival] = [$ship->getId(), $target->getId(), $fleet->getArrivedAt()];
        $this->em->clear();
        $this->rebuildFleetsAsBefore307();
        $columns = fn (): array => array_column(
            $this->em->getConnection()->fetchAllAssociative('PRAGMA table_info(fleets)'), 'name',
        );
        self::assertNotContains('route_destination_id', $columns());

        self::assertNotNull($session->findPlayer());

        self::assertEmpty(array_diff(['route_destination_id', 'route_leg', 'route_legs', 'route_full_tank'], $columns()));
        $this->em->clear();
        $this->clock->reset($arrival);
        self::assertSame(1, self::getContainer()->get(FleetArrivalService::class)->resolveArrivedFleets());
        self::assertTrue($this->em->find(Ship::class, $shipId)->getPlanet()?->getId()->equals($targetId));
    }

    // --- T-317: Kolonieschiff nur über versorgte Stopps ---------------------------------------

    public function test_a_colony_flight_over_a_stop_without_supplies_is_refused_and_nothing_changes(): void
    {
        $a = $this->planet(2, $this->player);
        $this->supply($a);
        $this->set($a, ResourceType::OXYGEN, 0);
        $target = $this->planet(4);
        $ship = $this->ship(ShipType::COLONY_SHIP);
        $state = fn (): array => [$this->stock($this->home), $this->stock($a), $ship->getTankTicks(), $ship->getColonySupplies(),
            $ship->getPlanet(), $ship->getFleet()];
        $before = $state();

        $blocker = self::getContainer()->get(ColonizePlanetCommandService::class)->preview($ship->getId(), $target->getId())->blocker;
        try {
            $this->colonize($ship, $target);
            self::fail('Stopp ohne Sauerstoff');
        } catch (StopoverSuppliesMissingException $e) {
            self::assertSame($e->getMessage(), $blocker);
            self::assertStringContainsString((string) $a->getId(), $e->getMessage());
            // 120 im Tank, 99 je Etappe.
            self::assertSame(['oxygen' => 78], $e->missing);
        }
        $this->em->flush();
        self::assertSame($before, $state());

        $this->set($a, ResourceType::OXYGEN, 78);
        $fleet = $this->colonize($ship, $target);
        $this->arriveLeg($fleet);
        self::assertTrue($fleet->isInTransit(), 'genau genug: kein Warten');
    }

    /**
     * T-337: Der Stopp muss 36 mittlere Transporter je 54 und dem Kolonieschiff 78 Wasser geben, zusammen 2022. Der Wassertank fasst 2100.
     * Mit 780 Einwohnern bleiben nach einem Tick genau 2022, mit 781 nur 2021: dann hilft kein Warten, nur ein Depot.
     */
    public function test_a_stop_and_a_berth_whose_population_drinks_too_much_name_the_depot(): void
    {
        $a = $this->planet(2, $this->player);
        $this->supply($a);
        $this->tankStock($a, 2100);
        $this->tankStock($this->home, 10_000);
        $target = $this->planet(4);
        $ship = $this->ship(ShipType::COLONY_SHIP);
        $escorts = [];
        for ($i = 0; $i < 36; ++$i) {
            $escorts[] = $this->ship(ShipType::TRANSPORT_MEDIUM)->getId();
        }
        $this->set($a, ResourceType::WATER, 2021);
        $service = self::getContainer()->get(ColonizePlanetCommandService::class);
        $refusals = self::getContainer()->get(RefusalText::class);

        $this->people($a, 780);
        $cause = $service->preview($ship->getId(), $target->getId(), $escorts)->cause;
        self::assertInstanceOf(StopoverSuppliesMissingException::class, $cause);
        self::assertSame([['water' => 1], []], [$cause->missing, $cause->tooSmall]);
        self::assertStringNotContainsString('Depot', $refusals->for($cause));

        $this->people($a, 781);
        $cause = $service->preview($ship->getId(), $target->getId(), $escorts)->cause;
        self::assertInstanceOf(StopoverSuppliesMissingException::class, $cause);
        self::assertEquals([new StorageTooSmall(ResourceType::WATER, 2022, 2100, 79)], $cause->tooSmall);
        self::assertStringContainsString('holds at most 2100 water and the population consumes 79 of it every tick, 2022 needed', $cause->getMessage());
        self::assertStringContainsString('davon verbraucht die Bevölkerung je Tick 79, nötig sind 2022. Baue dort ein Depot', $refusals->for($cause));

        // Dieselbe Regel am Liegeplatz: 18 leere Tanks zu je 113.
        $ships = array_map(static fn (): Ship => new Ship(ShipId::generate(), ShipType::TRANSPORT_LARGE, 0), range(1, 18));
        $tanks = self::getContainer()->get(ShipTankService::class);
        $this->set($a, ResourceType::WATER, 2033);
        foreach ([[660, []], [661, [new StorageTooSmall(ResourceType::WATER, 2034, 2100, 67)]]] as [$people, $expected]) {
            $a->getPopulation()->kill($a->getPopulation()->getTotal());
            $this->people($a, $people);
            try {
                $tanks->assertCovered($ships, $a, $this->player, 113);
                self::fail('2033 von 2034 Wasser');
            } catch (InsufficientShipSuppliesException $e) {
                self::assertSame(['water' => 1], $e->missing);
                self::assertEquals($expected, $e->tooSmall);
                self::assertSame($expected !== [], str_contains($refusals->for($e), 'Baue dort ein Depot'));
            }
        }
    }

    /**
     * T-337: Das Kolonieschiff braucht je Etappe 99, der Tank des kleinen Transporters fasst 96: je Etappe 3 aus der Fracht (6).
     * Reicht der Start-Tank (195), bleiben 3 für den Stopp und ein volles Nachtanken würde helfen: das Depot wird genannt. Mit 192
     * ist die Fracht am Stopp aufgebraucht, auch volle Tanks reichen nicht: kein Depot-Satz, obwohl 198 nie zugleich im Lager lägen.
     */
    public function test_used_up_cargo_does_not_blame_the_storage_of_the_stop(): void
    {
        $a = $this->planet(2, $this->player);
        $this->supply($a);
        $this->set($a, ResourceType::WATER, 0);
        $this->people($a, 2000);
        $a->getPopulation()->setCap(20_000);
        (new StockLedger())->growPopulation($a, 18_000);
        $this->em->flush();
        $target = $this->planet(4);
        $small = $this->ship(ShipType::TRANSPORT_SMALL);
        foreach (Ship::TANK_RESOURCES as $type) {
            $small->loadResourceCargo($type, 6);
        }
        $ships = [$this->ship(ShipType::COLONY_SHIP), $small];
        $router = self::getContainer()->get(FlightRouter::class);

        foreach ([195 => [195, [new StorageTooSmall(ResourceType::WATER, 195, 2100, 2000)]], 192 => [198, []]] as $atHome => [$missing, $tooSmall]) {
            $this->set($this->home, ResourceType::WATER, $atHome);
            try {
                $router->suppliedRoute($ships, $this->home, $target, $this->player, ShipType::COLONY_SHIP->getSpeed());
                self::fail('Am Stopp fehlt Wasser');
            } catch (StopoverSuppliesMissingException $e) {
                self::assertSame([$a, ['water' => $missing]], [$e->planet, $e->missing]);
                self::assertEquals($tooSmall, $e->tooSmall);
                self::assertSame($tooSmall !== [], str_contains($e->getMessage(), 'Storage too small'), $e->getMessage());
            }
        }
    }

    private function people(Planet $planet, int $total): void
    {
        $planet->getPopulation()->setCap(2000);
        (new StockLedger())->growPopulation($planet, $total - $planet->getPopulation()->getTotal());
        self::assertSame($total, $planet->getPopulation()->getTotal());
        $this->em->flush();
    }

    /**
     * Schnell über (2,0) ohne Sauerstoff: 4 Schritte. Versorgt über (0,2) und (2,3): 6 Schritte. Auch von (0,2) aus wäre
     * (2,0) schneller, das Schiff darf dort nicht umplanen.
     */
    public function test_a_slower_supplied_route_is_taken_and_kept_to_the_end(): void
    {
        $dry = $this->planet(2, $this->player);
        $first = $this->planet(0, $this->player, 2);
        $second = $this->planet(2, $this->player, 3);
        foreach ([$dry, $first, $second] as $planet) {
            $this->supply($planet);
        }
        $this->set($dry, ResourceType::OXYGEN, 0);
        $target = $this->planet(4, null, 1);
        $ship = $this->ship(ShipType::COLONY_SHIP);
        self::assertSame([$first, $second],
            self::getContainer()->get(ColonizePlanetCommandService::class)->preview($ship->getId(), $target->getId())->stops);

        $fleet = $this->colonize($ship, $target);

        foreach ([$first, $second, $target] as $i => $halt) {
            self::assertSame([$halt, $target, $i + 1, 3], $this->legState($fleet));
            self::assertTrue($fleet->isInTransit());
            $this->arriveLeg($fleet);
        }
        self::assertSame($this->player, $target->getPlayer());
    }

    public function test_the_refusal_names_every_resource_the_stop_lacks_with_its_amount(): void
    {
        $a = $this->planet(2, $this->player);
        $this->supply($a);
        // Je 21 bleiben im Tank, 99 braucht die Etappe: es fehlen 78 minus Bestand.
        $this->set($a, ResourceType::WATER, 0);
        $this->set($a, ResourceType::FOOD, 10);
        $this->set($a, ResourceType::OXYGEN, 77);
        $target = $this->planet(4);
        $ship = $this->ship(ShipType::COLONY_SHIP);

        try {
            $this->colonize($ship, $target);
            self::fail('Stopp ohne Vorrat');
        } catch (StopoverSuppliesMissingException $e) {
            self::assertEquals(['water' => 78, 'food' => 68, 'oxygen' => 1], $e->missing);
            foreach (['78 water', '68 food', '1 oxygen'] as $part) {
                self::assertStringContainsString($part, $e->getMessage());
            }
        }
    }

    /**
     * Wasser daheim nur für Vorräte und erste Etappe: die Vorräte dürfen nicht in den Tank, er kommt leer am Stopp an und
     * braucht dort 99 statt 78.
     */
    public function test_provisions_at_home_do_not_count_as_tank_water(): void
    {
        $a = $this->planet(2, $this->player);
        $this->supply($a);
        $target = $this->planet(4);
        $ship = $this->ship(ShipType::COLONY_SHIP);
        $colonize = self::getContainer()->get(ColonizePlanetCommandService::class);
        $provisions = $colonize->preview($ship->getId(), $target->getId())->provisions['water'];
        $this->set($this->home, ResourceType::WATER, $provisions + 99);
        $this->set($a, ResourceType::WATER, 98);

        try {
            $this->colonize($ship, $target);
            self::fail('Am Stopp fehlt ein Wasser');
        } catch (StopoverSuppliesMissingException $e) {
            self::assertSame(['water' => 1], $e->missing);
        }

        $this->set($a, ResourceType::WATER, 99);
        $fleet = $this->colonize($ship, $target);
        self::assertSame(0, $this->home->getResourceAmount(ResourceType::WATER));
        $this->arriveLeg($fleet);
        self::assertTrue($fleet->isInTransit());
    }

    /** A gibt 78, B gibt 99 Sauerstoff: genau genug. Mit 98 in B wird abgelehnt und B genannt. */
    public function test_with_just_enough_at_both_stops_the_colony_ship_arrives_without_waiting(): void
    {
        $a = $this->planet(2, $this->player);
        $b = $this->planet(4, $this->player);
        $this->supply($a);
        $this->supply($b);
        $this->set($a, ResourceType::OXYGEN, 78);
        $this->set($b, ResourceType::OXYGEN, 98);
        $target = $this->planet(6);
        $ship = $this->ship(ShipType::COLONY_SHIP);
        try {
            $this->colonize($ship, $target);
            self::fail('Am zweiten Stopp fehlt ein Sauerstoff');
        } catch (StopoverSuppliesMissingException $e) {
            self::assertSame([$b, ['oxygen' => 1]], [$e->planet, $e->missing]);
        }

        $this->set($b, ResourceType::OXYGEN, 99);
        $fleet = $this->colonize($ship, $target);
        foreach ([$a, $b, $target] as $i => $halt) {
            self::assertSame([$halt, $target, $i + 1, 3], $this->legState($fleet));
            self::assertTrue($fleet->isInTransit());
            $arrival = $fleet->getArrivedAt();
            $this->arriveLeg($fleet);
            if ($halt !== $target) {
                self::assertEquals($arrival, $fleet->getDepartedAt(), 'ohne Warten weiter');
            }
        }
        self::assertSame($this->player, $target->getPlayer());
    }

    /**
     * Schnell über A und B (2+2+1 Schritte), langsamer über A und C (2+2+2). B wird geleert, während das Schiff nach A
     * fliegt: ab A nimmt es C.
     */
    public function test_a_stop_emptied_in_flight_is_bypassed_over_another_supplied_route(): void
    {
        $a = $this->planet(2, $this->player);
        $b = $this->planet(4, $this->player);
        $c = $this->planet(3, $this->player, 2);
        foreach ([$a, $b, $c] as $planet) {
            $this->supply($planet);
        }
        $target = $this->planet(5);
        $fleet = $this->colonize($this->ship(ShipType::COLONY_SHIP), $target);
        self::assertSame([$a, $target, 1, 3], $this->legState($fleet));
        $this->tankStock($b, 0);

        foreach ([[$c, 2], [$target, 3]] as [$halt, $number]) {
            $this->arriveLeg($fleet);
            self::assertSame([$halt, $target, $number, 3], $this->legState($fleet));
            self::assertTrue($fleet->isInTransit());
        }
        $this->arriveLeg($fleet);
        self::assertSame($this->player, $target->getPlayer());
    }

    public function test_a_normal_fleet_over_a_stop_without_supplies_still_starts_and_waits_there(): void
    {
        $a = $this->planet(2, $this->player);
        $this->supply($a);
        $this->set($a, ResourceType::OXYGEN, 0);
        $this->set($this->home, ResourceType::OXYGEN, 114);
        $target = $this->planet(4, $this->player);
        $ship = $this->ship(ShipType::TRANSPORT_LARGE);
        $fleet = $this->fleet($ship);
        self::assertSame([$a], $this->preview($fleet, $target)->stops());

        $this->move($fleet, $target);
        $this->arriveLeg($fleet);

        self::assertTrue($fleet->isWaitingAtStopover());
        self::assertSame($a, $ship->getPlanet());
        self::assertStringContainsString('oxygen', (string) $this->reason($fleet));
    }

    // --- Helfer -------------------------------------------------------------------------------

    /** @return array{Planet, Planet, Planet} zwei versorgte Stopps und ein eigenes Ziel, je 2 Schritte */
    private function chain(): array
    {
        $chain = [$this->planet(2, $this->player), $this->planet(4, $this->player), $this->planet(6, $this->player)];
        $this->supply($chain[0]);
        $this->supply($chain[1]);

        return $chain;
    }

    /** @return array{Planet, Planet, Planet, Ship, Fleet} */
    private function waitingAtSecondStop(): array
    {
        [$a, $b, $target] = $this->chain();
        $this->tankStock($this->home, 130);
        $this->tankStock($a, 120);
        $this->tankStock($b, 0);
        $ship = $this->ship(ShipType::TRANSPORT_LARGE);
        $fleet = $this->fleet($ship);
        $this->move($fleet, $target);
        $this->arriveLeg($fleet);
        $this->arriveLeg($fleet);
        self::assertTrue($fleet->isWaitingAtStopover());

        return [$a, $b, $target, $ship, $fleet];
    }

    /**
     * Sauerstoff nur für die erste Etappe (99), der des Stopps geht während des Flugs verloren (T-317): das Schiff wartet dort.
     *
     * @return array{Ship, Fleet, Planet, Planet}
     */
    private function waitingColonyShip(): array
    {
        $a = $this->planet(2, $this->player);
        $this->supply($a);
        $this->set($this->home, ResourceType::OXYGEN, 99);
        $target = $this->planet(4);
        $ship = $this->ship(ShipType::COLONY_SHIP);
        $fleet = $this->colonize($ship, $target);
        $this->set($a, ResourceType::OXYGEN, 0);
        $this->arriveLeg($fleet);
        self::assertTrue($fleet->isWaitingAtStopover());

        return [$ship, $fleet, $a, $target];
    }

    /** @return array{?Planet, ?Planet, int, int} Ziel der Etappe, Endziel, Etappe, Etappen */
    private function legState(Fleet $fleet): array
    {
        return [$fleet->getTargetPlanet(), $fleet->getDestination(), $fleet->getRouteLeg(), $fleet->getRouteLegs()];
    }

    private function arriveLeg(Fleet $fleet): void
    {
        $this->clock->reset($fleet->getArrivedAt());
        $this->resolve();
    }

    /** Ankünfte und der neue Versuch wartender Flotten, den sonst der Welt-Tick macht (T-346). */
    private function resolve(): void
    {
        $arrivals = self::getContainer()->get(FleetArrivalService::class);
        $arrivals->resolveArrivedFleets();
        $arrivals->retryWaitingFleets($this->player, $this->clock->now());
    }

    private function reason(Fleet $fleet): ?string
    {
        return self::getContainer()->get(FleetRouteService::class)->waitingReason($fleet);
    }

    private function preview(Fleet $fleet, Planet $target): \App\Fleet\ValueObject\FlightRoute
    {
        return self::getContainer()->get(MoveFleetCommandService::class)->preview($fleet->getId(), $target->getId());
    }

    private function abort(Fleet $fleet): void
    {
        $this->bus->dispatch(new AbortFlightCommand($this->player->getId(), $fleet->getId()));
    }

    private function assertNoAbort(Player $player, Fleet $fleet): void
    {
        $state = fn (): array => [$fleet->getStatus(), $fleet->getOriginPlanet(), $fleet->getTargetPlanet(),
            $fleet->getDestination(), $fleet->getDepartedAt(), $fleet->getArrivedAt(), $fleet->getColonyFlight(),
            array_map(static fn (Ship $ship): int => $ship->getTankTicks(), $fleet->getShips()->toArray())];
        $before = $state();
        try {
            $this->bus->dispatch(new AbortFlightCommand($player->getId(), $fleet->getId()));
            self::fail('Abbruch hätte abgelehnt werden müssen');
        } catch (NoFlightToAbortException) {
        }
        self::assertSame($before, $state());
    }

    private function fleet(Ship $ship): Fleet
    {
        return $this->bus->dispatch(new CreateFleetCommand($this->player->getId(), [$ship->getId()]));
    }

    private function move(Fleet $fleet, Planet $target): void
    {
        $this->bus->dispatch(new MoveFleetCommand($fleet->getId(), $target->getId()));
    }

    private function colonize(Ship $ship, Planet $target): Fleet
    {
        return $this->bus->dispatch(new ColonizePlanetCommand($ship->getId(), $target->getId()));
    }

    private function research(string $slug): void
    {
        $this->em->persist(PlayerResearch::generate($this->player, $slug, 1));
        $this->em->flush();
    }

    private function planet(int $x, ?Player $owner = null, int $y = 0): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        BulkShares::set($planet, [ResourceType::IRON_ORE->value => 50, ResourceType::COAL->value => 50]);
        $key = $x . ':' . $y;
        if (!isset($this->systems[$key])) {
            $this->systems[$key] = SolarSystem::generate(SolarSystemId::generate());
            $this->systems[$key]->placeAt($x, $y);
            $this->em->persist($this->systems[$key]);
        }
        $this->systems[$key]->addPlanet($planet);
        $owner?->claimPlanet($planet);
        $this->em->persist($planet);
        $this->em->flush();
        if ($owner !== $this->player) {
            $this->explore($this->player, $planet->getSolarSystem());
        }

        return $planet;
    }

    private function lose(Planet $planet): void
    {
        $planet->setPlayer(null);
        $this->em->flush();
    }

    private function ship(ShipType $type): Ship
    {
        $ship = new Ship(id: ShipId::generate(), type: $type, populationAssigned: 0, cargoVolumeCapacity: 500);
        $ship->setPlanet($this->home);
        $this->em->persist($ship);
        $this->em->flush();

        return $ship;
    }

    private function supply(Planet $planet): void
    {
        foreach (['water' => 3000, 'food' => 2600, 'oxygen' => 1000, 'iron_ore' => 700, 'coal' => 100] as $resource => $amount) {
            $planet->ensureResource(ResourceType::from($resource))->setAmount($amount);
        }
        $this->em->flush();
    }

    private function set(Planet $planet, ResourceType $type, int $amount): void
    {
        $planet->ensureResource($type)->setAmount($amount);
        $this->em->flush();
    }

    private function tankStock(Planet $planet, int $amount): void
    {
        foreach (Ship::TANK_RESOURCES as $type) {
            $this->set($planet, $type, $amount);
        }
    }

    /** @return list<int> */
    private function stock(Planet $planet): array
    {
        return array_map($planet->getResourceAmount(...), Ship::TANK_RESOURCES);
    }

    /** Wie `DriveTest::rebuildFleetsAsBefore295()`: Tabelle ohne die Spalten neu anlegen. */
    private function rebuildFleetsAsBefore307(): void
    {
        $connection = $this->em->getConnection();
        $table = (new SchemaTool($this->em))
            ->getSchemaFromMetadata($this->em->getMetadataFactory()->getAllMetadata())
            ->getTable('fleets');
        foreach ($table->getForeignKeys() as $name => $key) {
            if ($key->getLocalColumns() === ['route_destination_id']) {
                $table->removeForeignKey($name);
            }
        }
        foreach ($table->getIndexes() as $name => $index) {
            if ($index->getColumns() === ['route_destination_id']) {
                $table->dropIndex($name);
            }
        }
        foreach (['route_destination_id', 'route_leg', 'route_legs', 'route_full_tank'] as $column) {
            $table->dropColumn($column);
        }
        $columns = implode(', ', array_map(static fn ($column): string => $column->getName(), $table->getColumns()));

        $connection->executeStatement(sprintf('CREATE TEMPORARY TABLE fleets_copy AS SELECT %s FROM fleets', $columns));
        $connection->executeStatement('DROP TABLE fleets');
        foreach ($connection->getDatabasePlatform()->getCreateTableSQL($table) as $sql) {
            $connection->executeStatement($sql);
        }
        $connection->executeStatement(sprintf('INSERT INTO fleets (%1$s) SELECT %1$s FROM fleets_copy', $columns));
        $connection->executeStatement('DROP TABLE fleets_copy');
    }
}
