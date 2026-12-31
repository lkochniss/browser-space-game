<?php

declare(strict_types=1);

namespace App\Tests\Trade\Service;

use App\Fleet\Service\FlightPlanner;
use App\Fleet\ValueObject\ColonyFlight;
use App\Planet\Command\ColonizePlanetCommand;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\SolarSystem\Model\SolarSystem;
use App\Tests\Planet\BulkShares;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Resource\Service\ResourceVolumeConfig;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipType;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Planet\KeepsEmptyColonies;
use App\Tests\Tick\WorldSnapshots;
use App\Tests\Trade\BindsRoutes;
use App\Tests\Trade\RoundTripWorld;
use App\Tick\Service\WorldTickService;
use App\Trade\Command\PauseRouteCommand;
use App\Trade\Command\ResumeRouteCommand;
use App\Trade\Model\TradeRoute;
use App\Trade\ValueObject\RouteGood;
use App\Trade\ValueObject\RouteSupplies;
use App\Trade\ValueObject\TradeRouteLeg;
use App\Trade\ValueObject\TradeRoutePauseReason;
use App\Trade\ValueObject\TradeRouteStatus;
use PHPUnit\Framework\Attributes\DataProvider;

/** T-358: Rückflugvorrat an der Quelle und der Notheimflug. */
final class EmergencyFlightTest extends IntegrationTestCase
{
    use KeepsEmptyColonies;
    use BindsRoutes;
    use RoundTripWorld;
    use WorldSnapshots;

    protected function setUp(): void
    {
        parent::setUp();
        self::keepEmptyColonies();
        $this->buildWorld();
    }

    /** @return iterable<string, array{int}> */
    public static function distances(): iterable
    {
        foreach ([1, 2, 3, 4] as $distance) {
            yield "$distance Schritte" => [$distance];
        }
    }

    // --- Vorrat an der Quelle -------------------------------------------------

    #[DataProvider('distances')]
    public function test_the_source_pays_both_directions_at_once_and_the_stocked_target_nothing(int $distance): void
    {
        $target = $this->planet($distance);
        $this->stockUp($target, 500);
        $this->set($this->home, ResourceType::IRON_BAR, 1000);
        $ship = $this->ship($this->home);
        $route = $this->route($this->home, $target, $ship);
        $oneWay = $this->oneWaySupplies($this->home, $target, $ship);

        $this->advance();

        self::assertTrue($this->fleetOf($ship)->isInTransit());
        $spent = 5000 - $this->amount($this->home);
        self::assertGreaterThanOrEqual(2 * $oneWay, $spent);
        self::assertSame($spent, $this->fresh($ship)->getSupply(ResourceType::WATER) + $this->fresh($ship)->getCargo()->getResource(ResourceType::WATER));

        for ($tick = 0; $tick < 3 * self::DAY && $this->fresh($route)->getTripCounter() < 1; ++$tick) {
            $this->advance();
        }
        $this->advanceUntilDocked($ship);
        self::assertSame([500, 500, 500], array_map(fn (ResourceType $type): int => $this->amount($target, $type), Ship::TANK_RESOURCES));
        self::assertNull($this->fleetOf($ship)->getStrandedSince());
    }

    /** Wer nur den Hinflug an der Quelle verlangt, flöge auch mit einer Einheit zu wenig. */
    #[DataProvider('distances')]
    public function test_with_one_unit_less_than_both_directions_the_route_waits_at_the_source(int $distance): void
    {
        $target = $this->planet($distance);
        $this->set($this->home, ResourceType::IRON_BAR, 1000);
        $ship = $this->ship($this->home);
        $route = $this->route($this->home, $target, $ship);
        $needed = 2 * $this->oneWaySupplies($this->home, $target, $ship);
        $this->stockUp($this->home, $needed - 1);

        $this->advance(2);

        self::assertTrue($this->fleetOf($ship)->isDocked());
        self::assertSame($needed - 1, $this->amount($this->home));
        self::assertSame([], $this->fresh($ship)->getCargo()->getResources());
        self::assertSame(TradeRouteStatus::ACTIVE, $this->fresh($route)->getStatus());
    }

    public function test_the_cargo_shrinks_by_the_room_of_the_return_supplies(): void
    {
        $near = $this->planet(1);
        $far = $this->planet(4);
        // T-379: Zum fernen Ziel geht es über den nahen Planeten, er muss dafür Vorrat haben.
        $this->stockUp($near, 500);
        $this->set($this->home, ResourceType::IRON_BAR, 5000);
        $nearShip = $this->ship($this->home, capacity: 200);
        $this->route($this->home, $near, $nearShip);
        $farShip = $this->ship($this->home, capacity: 200);
        $this->route($this->home, $far, $farShip);

        $this->advance();

        $iron = ResourceVolumeConfig::getMultiForResource(ResourceType::IRON_BAR);
        $supplies = [];
        foreach (Ship::TANK_RESOURCES as $type) {
            $supplies[$type->value] = $this->fresh($farShip)->getCargo()->getResource($type);
            self::assertGreaterThan(0, $supplies[$type->value]);
            self::assertSame(0, $this->fresh($nearShip)->getCargo()->getResource($type));
        }
        $loadedNear = $this->fresh($nearShip)->getCargo()->getResource(ResourceType::IRON_BAR);
        $loadedFar = $this->fresh($farShip)->getCargo()->getResource(ResourceType::IRON_BAR);
        self::assertSame((int) floor(200 / $iron), $loadedNear);
        self::assertGreaterThan(0, $loadedFar);
        self::assertLessThan($loadedNear, $loadedFar);
        $room = 200 - RouteSupplies::volumeOf($supplies);
        self::assertLessThanOrEqual($room, $loadedFar * $iron);
        self::assertGreaterThan($room - $iron - 1, $loadedFar * $iron, 'nur der Platz des Vorrats fehlt');
    }

    /** Eine Route von vor T-358, deren Schiff neben dem Rückflugvorrat nichts mehr laden kann. */
    public function test_a_running_route_without_room_for_cargo_pauses_as_out_of_range_and_loads_nothing(): void
    {
        $target = $this->planet(4);
        $this->set($this->home, ResourceType::IRON_BAR, 1000);
        $ship = $this->ship($this->home, ShipType::TRANSPORT_SMALL, 20);
        $route = $this->bindRoute($ship, $this->home, $target, new RouteGood(ResourceType::IRON_BAR, 500, 0));

        $this->advance();

        $route = $this->fresh($route);
        self::assertSame([TradeRouteStatus::PAUSED, TradeRoutePauseReason::OUT_OF_RANGE], [$route->getStatus(), $route->getPauseReason()]);
        self::assertTrue($this->fleetOf($ship)->isDocked());
        self::assertSame([], $this->fresh($ship)->getCargo()->getResources());
        self::assertSame([5000, 1000], [$this->amount($this->home), $this->amount($this->home, ResourceType::IRON_BAR)]);
    }

    // --- Notheimflug ----------------------------------------------------------

    public function test_the_emergency_flight_takes_exactly_twice_as_long_burns_nothing_and_loses_the_cargo_but_not_the_passengers(): void
    {
        $colony = $this->planet(3);
        $ship = $this->ship($this->home);
        $this->fly($ship, $colony);
        $ledger = new StockLedger();
        $ledger->growPopulation($this->fresh($colony), 50);
        $ledger->loadPopulationFromPlanet($this->fresh($colony), $this->fresh($ship), 10);
        $ledger->grantCargo($this->fresh($ship), ResourceType::IRON_BAR, 40);
        $this->fresh($ship)->setSupplies(1, 2, 3);
        $this->em->flush();
        $before = 5000 - $this->amount($this->home);
        $seconds = self::getContainer()->get(FlightPlanner::class)
            ->flight($this->fresh($colony), $this->fresh($this->home), $this->player(), $this->fresh($ship)->getType()->getSpeed())->seconds;

        $this->advance();
        $since = $this->fleetOf($ship)->getStrandedSince() ?? self::fail('sitzt nicht fest');
        $left = intdiv($since->getTimestamp() - $this->clock->now()->getTimestamp(), self::TICK) + self::DAY;
        $this->advance($left - 1);
        self::assertTrue($this->fleetOf($ship)->isDocked(), 'noch kein voller Tag');
        $this->advance();

        $fleet = $this->fleetOf($ship);
        self::assertSame([true, true], [$fleet->isInTransit(), $fleet->isEmergencyFlight()]);
        self::assertSame(self::DAY * self::TICK, $fleet->getDepartedAt()->getTimestamp() - $since->getTimestamp());
        self::assertSame(2 * $seconds, $fleet->getArrivedAt()->getTimestamp() - $fleet->getDepartedAt()->getTimestamp());
        self::assertSame(0, $fleet->getUsedSupplies($fleet->getArrivedAt()));
        self::assertSame([], $this->fresh($ship)->getCargo()->getResources());
        self::assertSame(10, $this->fresh($ship)->getCargo()->getPopCount());

        $this->advanceUntilDocked($ship);
        $ship = $this->fresh($ship);
        self::assertTrue($ship->getPlanet()?->getId()->equals($this->home->getId()));
        self::assertSame([1, 2, 3], array_map($ship->getSupply(...), Ship::TANK_RESOURCES));
        self::assertSame(10, $ship->getCargo()->getPopCount());
        self::assertSame($before, 5000 - $this->amount($this->home), 'kein Vorrat aus der Heimat');
        self::assertSame([0, 0], [$this->amount($this->home, ResourceType::IRON_BAR), $this->amount($colony, ResourceType::IRON_BAR)]);
    }

    public function test_the_world_loop_brings_the_ship_home_without_any_player_action(): void
    {
        $colony = $this->planet(2);
        $ship = $this->ship($this->home);
        $this->fly($ship, $colony);
        $this->emptyTank($ship);

        $this->clock->advanceSeconds((self::DAY + 1) * self::TICK);
        self::getContainer()->get(WorldTickService::class)->advanceTo($this->clock->now());

        self::assertTrue($this->fleetOf($ship)->isEmergencyFlight());
    }

    public function test_from_an_own_colony_a_hand_flown_fleet_takes_the_nearest_own_planet_not_the_home(): void
    {
        $colony = $this->planet(2);
        $neighbour = $this->planet(3);
        $ship = $this->ship($this->home);
        $this->fly($ship, $colony);
        $this->emptyTank($ship);

        $this->assertLeavesAfterADayFor($ship, $neighbour);
    }

    public function test_from_a_foreign_planet_a_hand_flown_fleet_flies_to_the_nearest_own_planet(): void
    {
        $stranger = new Player(PlayerId::generate());
        $this->em->persist($stranger);
        $this->em->flush();
        $foreign = $this->planet(3, $stranger);
        $colony = $this->planet(2);
        $ship = $this->ship($this->home);
        $this->stockUp($colony, 500);
        $this->explore($this->player(), $this->em->find(SolarSystem::class, $this->systems[3]->getId()));
        $this->fly($ship, $foreign);
        $this->stockUp($colony, 0);
        self::assertTrue($this->fleetOf($ship)->getOriginPlanet()?->getId()->equals($foreign->getId()));
        $this->emptyTank($ship);

        $this->assertLeavesAfterADayFor($ship, $colony);
    }

    public function test_from_the_rim_of_a_system_a_hand_flown_fleet_flies_to_the_nearest_own_planet(): void
    {
        $colony = $this->planet(1);
        $ship = $this->ship($this->home);
        $this->explore($this->player(), $this->em->find(SolarSystem::class, $this->systems[2]->getId()));
        $this->fly($ship, $this->systems[2]);
        self::assertTrue($this->fleetOf($ship)->isAtRim());
        $this->emptyTank($ship);

        $this->assertLeavesAfterADayFor($ship, $colony);
    }

    /** Gegenprobe: wer mit dem Tank noch wegkommt oder zu Hause liegt, bleibt. */
    public function test_a_fleet_that_can_still_leave_or_is_at_home_stays(): void
    {
        // T-366: Nach dem Rückflug von Hand zählt nur eine echte Heimat als Zuhause.
        $this->fresh($this->home)->markAsHome();
        $this->em->flush();
        $colony = $this->planet(2);
        $away = $this->ship($this->home);
        $this->fly($away, $colony);
        $this->fresh($away)->setSupplies(90, 90, 90);
        $this->em->flush();
        $atHome = $this->ship($this->home);
        $this->fly($atHome, $colony);
        $this->stockUp($colony, 500);
        $this->fly($atHome, $this->home);
        $this->stockUp($colony, 0);
        $this->emptyTank($atHome);
        $this->stockUp($this->home, 0);

        $this->advance(3 * self::DAY);

        foreach ([$away, $atHome] as $ship) {
            self::assertTrue($this->fleetOf($ship)->isDocked());
            self::assertNull($this->fleetOf($ship)->getStrandedSince());
        }
    }

    public function test_the_route_source_comes_first_even_if_another_own_planet_is_nearer(): void
    {
        $target = $this->planet(3);
        $this->planet(2);
        [$route, $ship] = $this->strandedAtTarget($target);

        $this->advance(self::DAY + 1);

        self::assertTrue($this->fleetOf($ship)->getDestination()?->getId()->equals($this->home->getId()));
        self::assertSame(TradeRouteLeg::GOING_TO_SOURCE, $this->fresh($route)->getCurrentLeg());
    }

    public function test_with_the_source_lost_the_ship_flies_to_another_own_planet(): void
    {
        $source = $this->planet(2);
        $this->stockUp($source, 5000);
        $this->set($source, ResourceType::IRON_BAR, 1000);
        $target = $this->planet(3);
        [, $ship] = $this->strandedAtTarget($target, $source);
        $this->fresh($source)->setPlayer(null);
        $this->em->flush();

        $this->advance(self::DAY + 2);

        $fleet = $this->fleetOf($ship);
        self::assertTrue($fleet->isEmergencyFlight());
        self::assertTrue($fleet->getDestination()?->getId()->equals($this->home->getId()), 'nicht die verlorene Quelle, obwohl sie näher ist');
    }

    public function test_without_any_own_planet_the_ship_keeps_waiting_and_leaves_once_there_is_one(): void
    {
        $colony = $this->planet(2);
        $ship = $this->ship($this->home);
        $this->fly($ship, $colony);
        $this->emptyTank($ship);
        $this->fresh($colony)->setPlayer(null);
        $this->fresh($this->home)->setPlayer(null);
        $this->em->flush();

        $this->advance(3 * self::DAY);
        $fleet = $this->fleetOf($ship);
        self::assertTrue($fleet->isDocked());
        self::assertTrue($fleet->getOriginPlanet()?->getId()->equals($colony->getId()));

        $this->player()->claimPlanet($this->fresh($this->home));
        $this->em->flush();
        $this->advance(self::DAY + 1);
        self::assertTrue($this->fleetOf($ship)->isEmergencyFlight());
    }

    public function test_the_ship_of_a_paused_route_comes_home_and_the_route_stays_paused_until_resumed(): void
    {
        $target = $this->planet(2);
        [$route, $ship] = $this->strandedAtTarget($target, pause: true);

        $this->advance(self::DAY + 1);
        self::assertTrue($this->fleetOf($ship)->isEmergencyFlight());
        $this->advanceUntilDocked($ship);
        $this->advance(self::DAY);

        self::assertSame([TradeRouteStatus::PAUSED, TradeRoutePauseReason::PLAYER], [$this->fresh($route)->getStatus(), $this->fresh($route)->getPauseReason()]);
        self::assertTrue($this->fresh($ship)->getPlanet()?->getId()->equals($this->home->getId()));

        $this->bus->dispatch(new ResumeRouteCommand($route->getId()));
        $this->advance(3);
        self::assertTrue($this->fleetOf($ship)->isInTransit());
        self::assertFalse($this->fleetOf($ship)->isEmergencyFlight());
    }

    public function test_a_colony_ship_waiting_at_a_dry_stopover_flies_home_with_its_settlers(): void
    {
        (new StockLedger())->growPopulation($this->fresh($this->home), 200);
        $this->em->flush();
        $stop = $this->planet(2);
        $this->stockUp($stop, 500);
        foreach ([ResourceType::IRON_ORE->value => 700, ResourceType::COAL->value => 100] as $type => $amount) {
            BulkShares::set($this->fresh($this->home), [ResourceType::IRON_ORE->value => 60, ResourceType::COAL->value => 40]);
            $this->set($this->home, ResourceType::from($type), $amount);
        }
        $free = Planet::generatePlanet(PlanetId::generate());
        $this->em->find(SolarSystem::class, $this->systems[4]->getId())->addPlanet($free);
        $this->em->persist($free);
        $this->em->flush();
        $ship = $this->ship($this->home, ShipType::COLONY_SHIP);
        $this->explore($this->player(), $this->em->find(SolarSystem::class, $this->systems[4]->getId()));
        $this->bus->dispatch(new ColonizePlanetCommand($ship->getId(), $free->getId()));
        $settlers = $this->fresh($ship)->getCargo()->getPopCount();
        $this->stockUp($stop, 0);
        for ($tick = 0; $tick < 2 * self::DAY && $this->fleetOf($ship)->isInTransit(); ++$tick) {
            $this->advance();
        }
        self::assertTrue($this->fleetOf($ship)->isWaitingAtStopover());

        for ($tick = 0; $tick < self::DAY + 2 && $this->fleetOf($ship)->isDocked(); ++$tick) {
            $this->advance();
        }

        $fleet = $this->fleetOf($ship);
        self::assertSame([true, ColonyFlight::RETURNING], [$fleet->isEmergencyFlight(), $fleet->getColonyFlight()]);
        self::assertSame($settlers, $this->fresh($ship)->getCargo()->getPopCount());
        for ($tick = 0; $tick < 3 * self::DAY && $this->fresh($ship)->getPlanet() === null; ++$tick) {
            $this->advance();
        }
        self::assertTrue($this->fresh($ship)->getPlanet()?->getId()->equals($this->home->getId()));
        self::assertFalse($this->fresh($free)->isOwnedBy($this->player()));
    }

    /** @return iterable<string, array{bool}> */
    public static function storage(): iterable
    {
        yield 'volles Lager' => [true];
        yield 'Platz im Lager' => [false];
    }

    #[DataProvider('storage')]
    public function test_supplies_left_over_stay_aboard_while_the_source_storage_is_full(bool $full): void
    {
        $target = $this->planet(2);
        $this->set($this->home, ResourceType::IRON_BAR, 1000);
        $ship = $this->ship($this->home);
        $route = $this->route($this->home, $target, $ship);
        for ($tick = 0; $tick < self::DAY && $this->fresh($route)->getCurrentLeg() !== TradeRouteLeg::GOING_TO_SOURCE; ++$tick) {
            $this->advance();
        }
        (new StockLedger())->grantCargo($this->fresh($ship), ResourceType::WATER, 20);
        $this->em->flush();
        $limit = $this->fresh($this->home)->getStorageLimitQuantity(ResourceType::WATER, $this->clock->now());
        $stock = $full ? $limit : 0;
        $this->set($this->home, ResourceType::WATER, $stock);
        // Nichts zu liefern: sonst lüde die Route den Vorrat gleich wieder ein.
        $this->set($this->home, ResourceType::IRON_BAR, 0);

        $this->advanceUntilDocked($ship);
        $this->advance();

        self::assertSame(TradeRouteStatus::ACTIVE, $this->fresh($route)->getStatus());
        self::assertSame(
            $full ? [$limit, 20] : [20, 0],
            [$this->amount($this->home), $this->fresh($ship)->getCargo()->getResource(ResourceType::WATER)],
        );
    }

    /** Stand von vor T-358: keine gemerkten Rückflugvorräte, keine Uhr, die schon läuft. */
    public function test_a_fleet_from_an_old_save_without_the_new_values_comes_home_after_a_day(): void
    {
        $colony = $this->planet(2);
        $ship = $this->ship($this->home);
        $this->fly($ship, $colony);
        $this->emptyTank($ship);
        $this->em->getConnection()->executeStatement('UPDATE fleets SET return_supplies = NULL, stranded_since = NULL, consumption_permille = NULL');
        $this->em->clear();

        $this->assertLeavesAfterADayFor($ship, $this->home);
    }

    public function test_one_long_jump_equals_many_single_ticks_with_emergency_flights(): void
    {
        $colony = $this->planet(2);
        $far = $this->planet(4);
        $this->set($this->home, ResourceType::IRON_BAR, 1000);
        [, $routed] = $this->strandedAtTarget($far);
        $byHand = $this->ship($this->home);
        $this->fly($byHand, $colony);
        $this->emptyTank($byHand);
        // Mitten im Flug und lange danach, wenn die Route wieder fährt.
        foreach ([self::DAY + 10, 5 * self::DAY] as $ticks) {
            $start = $this->clock->now();
            $save = $this->dump();

            $this->advance($ticks);
            $long = $this->comparable($this->dump());
            $emergency = $this->fleetOf($routed)->isEmergencyFlight();
            $this->restore($save, $start);
            for ($tick = 0; $tick < $ticks; ++$tick) {
                $this->advance();
            }

            self::assertEquals($long, $this->comparable($this->dump()), "$ticks Ticks");
            if ($ticks < 2 * self::DAY) {
                self::assertTrue($emergency, 'der Sprung enthält den Notheimflug');
            }
            $this->restore($save, $start);
        }
    }

    private function oneWaySupplies(Planet $source, Planet $target, Ship $ship): int
    {
        return self::getContainer()->get(FlightPlanner::class)
            ->flight($this->fresh($source), $this->fresh($target), $this->player(), $this->fresh($ship)->getType()->getSpeed())->supplies();
    }

    /**
     * Die Route fliegt wirklich hin, am Ziel geht der Rückflugvorrat verloren.
     *
     * @return array{TradeRoute, Ship}
     */
    private function strandedAtTarget(Planet $target, ?Planet $source = null, bool $pause = false): array
    {
        $source ??= $this->home;
        if ($this->amount($source, ResourceType::IRON_BAR) === 0) {
            $this->set($source, ResourceType::IRON_BAR, 1000);
        }
        $ship = $this->ship($source);
        $route = $this->route($source, $target, $ship);
        $this->advance();
        self::assertSame(TradeRouteLeg::GOING_TO_TARGET, $this->fresh($route)->getCurrentLeg());
        // Am Ziel liegen bleibt nur, wem vor der Ankunft Tank und Fracht leer werden.
        $arrival = $this->fleetOf($ship)->getArrivedAt();
        while ($arrival->getTimestamp() - $this->clock->now()->getTimestamp() > self::TICK) {
            $this->advance();
        }
        if ($pause) {
            $this->bus->dispatch(new PauseRouteCommand($route->getId()));
        }
        $aboard = $this->fresh($ship);
        $aboard->setSupplies(0, 0, 0);
        foreach (Ship::TANK_RESOURCES as $type) {
            if ($aboard->getCargo()->getResource($type) > 0) {
                (new StockLedger())->jettison($aboard, $type, $aboard->getCargo()->getResource($type));
            }
        }
        $this->em->flush();
        $this->advance();
        self::assertTrue($this->fleetOf($ship)->isDocked());

        return [$route, $ship];
    }

    private function assertLeavesAfterADayFor(Ship $ship, Planet $destination): void
    {
        $this->advance(self::DAY);
        self::assertTrue($this->fleetOf($ship)->isDocked(), 'noch kein voller Tag');
        $this->advance();
        $fleet = $this->fleetOf($ship);
        self::assertSame([true, true], [$fleet->isInTransit(), $fleet->isEmergencyFlight()]);
        self::assertTrue($fleet->getDestination()?->getId()->equals($destination->getId()), 'falsches Ziel');
        $this->advanceUntilDocked($ship);
        self::assertTrue($this->fresh($ship)->getPlanet()?->getId()->equals($destination->getId()));
    }
}
