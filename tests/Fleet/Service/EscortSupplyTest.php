<?php

declare(strict_types=1);

namespace App\Tests\Fleet\Service;

use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Fleet\Command\AbortFlightCommand;
use App\Fleet\Command\CreateFleetCommand;
use App\Fleet\Command\MoveFleetCommand;
use App\Fleet\Exception\InvalidFleetCompositionException;
use App\Fleet\Exception\JumpRangeExceededException;
use App\Fleet\Exception\StopoverSuppliesMissingException;
use App\Fleet\Model\Fleet;
use App\Fleet\Service\FleetArrivalService;
use App\Fleet\Service\MoveFleetCommandService;
use App\Planet\Command\AbortColonyFlightCommand;
use App\Planet\Command\ColonizePlanetCommand;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Research\Model\PlayerResearch;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Exception\FlightOutOfRangeException;
use App\Ship\Exception\InsufficientShipSuppliesException;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\IntegrationTestCase;
use App\Fleet\ValueObject\ColonyFlight;
use App\Fleet\ValueObject\FleetRefusal;
use App\GameState\Service\FleetOverviewService;
use App\Trade\Command\CreateFixedRouteCommand;
use App\Trade\Exception\ShipAlreadyBoundException;
use App\Trade\ValueObject\RouteGood;
use PHPUnit\Framework\Attributes\DataProvider;
use DateTimeImmutable;

/**
 * T-328: Transporter versorgen die Flotte aus ihrer Fracht.
 *
 * Ein Standardschiff (Tank 96) neben einem großen Transporter (Tank 192, Tempo 0,6): 1 Schritt sind mit den Wegen zu und von den
 * Rändern (T-333) 74 Ticks, hin und zurück 148. Dem Standardschiff fehlen dafür 52 je Rohstoff. 2 Schritte sind 114 Ticks.
 */
final class EscortSupplyTest extends IntegrationTestCase
{
    private CommandBusInterface $bus;
    private AdjustableClock $clock;
    private Player $player;
    private Planet $home;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->player = new Player(PlayerId::generate());
        $this->em->persist($this->player);
        $this->home = $this->planet(0, true);
        (new StockLedger())->growPopulation($this->home, 100);
        $this->em->persist(PlayerResearch::generate($this->player, 'ftl_hyperdrive', 1));
        $this->em->flush();
    }

    public function test_cargo_covers_the_way_home_and_only_what_the_tanks_lack_is_burnt(): void
    {
        $free = $this->planet(1, false);
        [$transport, $fleet] = $this->mixedFleet(70);

        $route = $this->preview($fleet, $free);
        self::assertSame([], $route->cargoUse);
        self::assertSame(['water' => 52, 'food' => 52, 'oxygen' => 52], $route->cargoHome);

        $this->move($fleet, $free);
        $this->arrive($fleet);
        self::assertSame([70, 70, 70], $this->cargo($transport));

        self::assertSame(['water' => 52, 'food' => 52, 'oxygen' => 52], $this->preview($fleet, $this->home)->cargoUse);
        $this->move($fleet, $this->home);
        $this->arrive($fleet);
        self::assertSame([18, 18, 18], $this->cargo($transport));
        self::assertSame($this->home, $transport->getPlanet());
    }

    public function test_one_unit_short_is_refused_without_a_change(): void
    {
        $free = $this->planet(1, false);
        [$transport, $fleet] = $this->mixedFleet(52);
        (new StockLedger())->unloadToPlanet($transport, $this->home, ResourceType::OXYGEN, 1, null);
        $before = [$this->stock($this->home), $this->cargo($transport)];

        try {
            $this->move($fleet, $free);
            self::fail();
        } catch (FlightOutOfRangeException $e) {
            self::assertSame(['oxygen' => 1], $e->missing);
        }
        self::assertSame($before, [$this->stock($this->home), $this->cargo($transport)]);
        self::assertTrue($fleet->isDocked());
    }

    public function test_cargo_does_not_extend_the_jump_range(): void
    {
        [, $fleet] = $this->mixedFleet(500);
        $this->expectException(JumpRangeExceededException::class);
        $this->move($fleet, $this->planet(3, false));
    }

    public function test_a_stop_without_stock_does_not_burn_cargo_needed_later(): void
    {
        $stop = $this->planet(1, true);
        $this->setTankStock($stop, 0);
        $free = $this->planet(2, false);
        [$transport, $fleet] = $this->mixedFleet(70);
        $this->setTankStock($this->home, 148); // nur die erste Etappe

        $this->move($fleet, $free);
        $this->arrive($fleet);
        self::assertTrue($fleet->isWaitingAtStopover());
        self::assertSame([70, 70, 70], $this->cargo($transport));

        $this->setTankStock($stop, 500);
        $this->resolve();
        self::assertTrue($fleet->isInTransit());
        $this->arrive($fleet);
        self::assertSame($free, $transport->getPlanet());
        self::assertSame([70, 70, 70], $this->cargo($transport));
    }

    public function test_an_aborted_flight_keeps_the_cargo_but_for_what_was_flown(): void
    {
        [$transport, $fleet] = $this->mixedFleet(240);
        $this->setTankStock($this->home, 0);
        $rim = $this->planet(1, false)->getSolarSystem();

        // T-333: Zum Rand und zurück je 57 Vorrat, in 6800 s.
        $this->bus->dispatch(new MoveFleetCommand($fleet->getId(), $rim->getId()));
        $this->clock->advanceSeconds(1190); // 9,97 je Schiff, aufgerundet 10
        $this->bus->dispatch(new AbortFlightCommand($this->player->getId(), $fleet->getId()));
        self::assertSame([220, 220, 220], $this->cargo($transport));
        $this->arrive($fleet);
        self::assertSame([200, 200, 200], $this->cargo($transport));
        self::assertSame($this->home, $transport->getPlanet());
    }

    public function test_an_escort_carries_the_colony_ship_past_a_dry_stop_and_stays_at_the_colony(): void
    {
        $stop = $this->planet(2, true);
        $this->setTankStock($stop, 0);
        $free = $this->planet(4, false);
        $colony = $this->ship(ShipType::COLONY_SHIP);
        try {
            $this->bus->dispatch(new ColonizePlanetCommand($colony->getId(), $free->getId()));
            self::fail();
        } catch (StopoverSuppliesMissingException) {
        }
        $escort = $this->ship(ShipType::TRANSPORT_LARGE, 200);

        $fleet = $this->bus->dispatch(new ColonizePlanetCommand($colony->getId(), $free->getId(), [$escort->getId()]));
        $this->arrive($fleet);

        self::assertTrue($free->isOwnedBy($this->player));
        self::assertSame($free, $escort->getPlanet());
        self::assertNull($escort->getFleet());
        // 4 Schritte am Stück sind 194: 74 mehr als der Tank des Kolonieschiffs, 2 mehr als der des Transporters.
        self::assertSame([124, 124, 124], $this->cargo($escort));
        $this->em->clear();
        self::assertSame([], $this->em->getRepository(Fleet::class)->findAll());
    }

    public function test_an_aborted_colony_flight_returns_the_escort_too(): void
    {
        $free = $this->planet(2, false);
        $colony = $this->ship(ShipType::COLONY_SHIP);
        $escort = $this->ship(ShipType::TRANSPORT_SMALL, 50);
        $fleet = $this->bus->dispatch(new ColonizePlanetCommand($colony->getId(), $free->getId(), [$escort->getId()]));
        $this->clock->advanceSeconds(120);
        $this->bus->dispatch(new AbortColonyFlightCommand($this->player->getId(), $fleet->getId()));
        $this->arrive($fleet);

        self::assertSame([$this->home, $this->home], [$colony->getPlanet(), $escort->getPlanet()]);
        self::assertSame([null, null], [$colony->getFleet(), $escort->getFleet()]);
        self::assertSame([50, 50, 50], $this->cargo($escort));
    }

    public function test_only_transports_can_escort(): void
    {
        $colony = $this->ship(ShipType::COLONY_SHIP);
        $other = $this->ship(ShipType::GENERIC);
        $this->expectException(InvalidFleetCompositionException::class);
        $this->bus->dispatch(new ColonizePlanetCommand($colony->getId(), $this->planet(2, false)->getId(), [$other->getId()]));
    }

    public function test_stock_and_cargo_together_have_to_cover_the_flight(): void
    {
        $target = $this->planet(1, true);
        [$transport, $fleet] = $this->mixedFleet(60);
        $this->setTankStock($this->home, 87); // 148 nötig
        try {
            $this->move($fleet, $target);
            self::fail();
        } catch (InsufficientShipSuppliesException $e) {
            self::assertSame(['water' => 1, 'food' => 1, 'oxygen' => 1], $e->missing);
        }
        $this->setTankStock($this->home, 88);
        self::assertSame(['water' => 60, 'food' => 60, 'oxygen' => 60], $this->preview($fleet, $target)->cargoUse);
        $this->move($fleet, $target);
        $this->arrive($fleet);
        self::assertSame([0, 0, 0], $this->cargo($transport));
    }

    /** @return iterable<string, array{string}> */
    public static function lostClaims(): iterable
    {
        yield 'Ziel inzwischen vergeben' => ['taken'];
        yield 'Planeten-Limit inzwischen erreicht' => ['cap'];
    }

    #[DataProvider('lostClaims')]
    public function test_a_colony_flight_that_may_not_found_brings_everyone_home_and_loses_only_what_was_flown(string $case): void
    {
        $free = $this->planet(1, false);
        $colony = $this->ship(ShipType::COLONY_SHIP);
        $escort = $this->ship(ShipType::TRANSPORT_LARGE, 200);
        $before = $this->total($this->home);
        $fleet = $this->bus->dispatch(new ColonizePlanetCommand($colony->getId(), $free->getId(), [$escort->getId()]));
        if ($case === 'taken') {
            $stranger = new Player(PlayerId::generate());
            $this->em->persist($stranger);
            $stranger->claimPlanet($free);
            $this->em->flush();
        } else {
            foreach ([5, 6, 7, 8] as $x) {
                $this->planet($x, true);
            }
        }

        $this->arrive($fleet);
        self::assertSame(ColonyFlight::RETURNING, $fleet->getColonyFlight());
        $this->arrive($fleet);

        self::assertFalse($free->isOwnedBy($this->player));
        self::assertSame([$this->home, $this->home], [$colony->getPlanet(), $escort->getPlanet()]);
        self::assertSame([null, null], [$colony->getFleet(), $escort->getFleet()]);
        // 74 Ticks hin aus den Tanks, 74 zurück für beide Schiffe aus der Fracht.
        self::assertSame([52, 52, 52], $this->cargo($escort));
        self::assertSame($this->minus($before, 296), $this->total($this->home));
    }

    public function test_escorts_of_a_destroyed_colony_ship_fly_home_from_the_target(): void
    {
        $free = $this->planet(2, false);
        $colony = $this->ship(ShipType::COLONY_SHIP);
        $escort = $this->ship(ShipType::TRANSPORT_LARGE, 200);
        $fleet = $this->bus->dispatch(new ColonizePlanetCommand($colony->getId(), $free->getId(), [$escort->getId()]));
        $this->destroy($fleet, $colony);
        $before = $this->total($this->home);

        $this->arrive($fleet);
        self::assertNull($free->getPlayer());
        $this->arrive($fleet);

        self::assertSame($this->home, $escort->getPlanet());
        self::assertNull($escort->getFleet());
        // Nur noch der Transporter fliegt: 114 aus dem Tank hin, 114 aus der Fracht zurück.
        self::assertSame([86, 86, 86], $this->cargo($escort));
        self::assertSame($this->minus($before, 228), $this->total($this->home));
    }

    public function test_escorts_of_a_destroyed_colony_ship_stay_as_a_normal_fleet_at_the_stop(): void
    {
        $stop = $this->planet(2, true);
        $free = $this->planet(4, false);
        $colony = $this->ship(ShipType::COLONY_SHIP);
        $escort = $this->ship(ShipType::TRANSPORT_LARGE, 10);
        $fleet = $this->bus->dispatch(new ColonizePlanetCommand($colony->getId(), $free->getId(), [$escort->getId()]));
        $this->destroy($fleet, $colony);

        $this->arrive($fleet);
        $this->resolve();

        self::assertTrue($fleet->isDocked());
        self::assertNull($fleet->getColonyFlight());
        self::assertFalse($fleet->isWaitingAtStopover());
        self::assertSame($stop, $escort->getPlanet());
        self::assertSame($fleet, $escort->getFleet());
        self::assertSame([10, 10, 10], $this->cargo($escort));
    }

    public function test_aborting_at_a_stop_leaves_all_ships_and_cargo_there(): void
    {
        [$colony, $escort, $fleet, $stop] = $this->waitingColonyFlight();
        $before = $this->total($this->home, $stop);

        $this->bus->dispatch(new AbortColonyFlightCommand($this->player->getId(), $fleet->getId()));

        self::assertSame([$stop, $stop], [$colony->getPlanet(), $escort->getPlanet()]);
        self::assertSame([null, null], [$colony->getFleet(), $escort->getFleet()]);
        self::assertSame([10, 10, 10], $this->cargo($escort));
        self::assertSame($before, $this->total($this->home, $stop));
    }

    public function test_restarting_a_waiting_colony_ship_without_its_escort_leaves_a_normal_fleet(): void
    {
        [$colony, $escort, $old, $stop] = $this->waitingColonyFlight();
        $this->setTankStock($stop, 500);
        $free = $old->getDestination();
        $before = $this->total($this->home, $stop);

        $new = $this->bus->dispatch(new ColonizePlanetCommand($colony->getId(), $free->getId()));

        self::assertNotSame($old, $new);
        self::assertSame([$colony], array_values($new->getShips()->toArray()));
        self::assertSame($old, $escort->getFleet());
        self::assertSame([$escort], array_values($old->getShips()->toArray()));
        self::assertNull($old->getColonyFlight());
        self::assertFalse($old->isWaitingAtStopover());
        self::assertSame($stop, $escort->getPlanet());
        self::assertSame([10, 10, 10], $this->cargo($escort));
        // Nachtanken bucht nur um.
        self::assertSame($before, $this->total($this->home, $stop));

        $this->arrive($new);
        self::assertTrue($free->isOwnedBy($this->player));
        self::assertTrue($old->isDocked());
        self::assertSame($stop, $escort->getPlanet());
    }

    public function test_founding_with_two_escorts_loses_only_what_was_flown(): void
    {
        $free = $this->planet(2, false);
        $colony = $this->ship(ShipType::COLONY_SHIP);
        $first = $this->ship(ShipType::TRANSPORT_LARGE, 200);
        $second = $this->ship(ShipType::TRANSPORT_LARGE, 30);
        $before = $this->total($this->home);

        $fleet = $this->bus->dispatch(new ColonizePlanetCommand($colony->getId(), $free->getId(), [$first->getId(), $second->getId()]));
        $this->arrive($fleet);

        self::assertSame([$free, $free], [$first->getPlanet(), $second->getPlanet()]);
        self::assertSame([[200, 200, 200], [30, 30, 30]], [$this->cargo($first), $this->cargo($second)]);
        $this->em->clear();
        $home = $this->em->find(Planet::class, $this->home->getId());
        $colonyPlanet = $this->em->find(Planet::class, $free->getId());
        // Drei Schiffe, 114 Ticks.
        self::assertSame($this->minus($before, 342), $this->total($home, $colonyPlanet));
    }

    public function test_the_cargo_of_several_transports_is_added_up(): void
    {
        $free = $this->planet(1, false);
        $generic = $this->ship(ShipType::GENERIC);
        $first = $this->ship(ShipType::TRANSPORT_LARGE, 25);
        $second = $this->ship(ShipType::TRANSPORT_LARGE, 26);
        $fleet = $this->bus->dispatch(new CreateFleetCommand($this->player->getId(), [$generic->getId(), $first->getId(), $second->getId()]));
        try {
            $this->move($fleet, $free);
            self::fail();
        } catch (FlightOutOfRangeException $e) {
            self::assertSame(['water' => 1, 'food' => 1, 'oxygen' => 1], $e->missing);
        }
        foreach (Ship::TANK_RESOURCES as $type) {
            $second->loadResourceCargo($type, 7); // 25 + 33: keiner reicht allein
        }
        $this->em->flush();
        $before = $this->total($this->home);

        $this->move($fleet, $free);
        $this->arrive($fleet);
        $this->move($fleet, $this->home);
        $this->arrive($fleet);

        self::assertSame(
            [6, 6, 6],
            array_map(static fn (int $a, int $b): int => $a + $b, $this->cargo($first), $this->cargo($second)),
        );
        // Drei Schiffe zu je 148.
        self::assertSame($this->minus($before, 444), $this->total($this->home));
    }

    public function test_the_shown_cargo_sinks_during_the_flight_once_the_tank_is_empty(): void
    {
        $free = $this->planet(1, false);
        [$transport, $fleet] = $this->mixedFleet(70);
        $this->move($fleet, $free);
        $this->arrive($fleet);
        $this->move($fleet, $this->home);

        $this->clock->advanceSeconds(1180); // 10 von 74 je Schiff, das Standardschiff hat noch 12 im Tank
        self::assertSame([70, 70, 70], $this->shownCargo($transport));
        $this->clock->advanceSeconds(3570); // 40, das sind 18 über dem Tank
        self::assertSame([52, 52, 52], $this->shownCargo($transport));
        self::assertSame([70, 70, 70], $this->cargo($transport), 'gebucht wird erst bei der Ankunft');
        $this->arrive($fleet);
        self::assertSame([18, 18, 18], $this->shownCargo($transport));
    }

    /** @return iterable<string, array{string, class-string<\Throwable>, FleetRefusal|null}> */
    public static function badEscorts(): iterable
    {
        yield 'anderswo' => ['elsewhere', InvalidFleetCompositionException::class, FleetRefusal::DIFFERENT_PLANETS];
        yield 'im Bau' => ['building', InvalidFleetCompositionException::class, FleetRefusal::SHIP_NOT_READY];
        yield 'im Flug' => ['flying', InvalidFleetCompositionException::class, FleetRefusal::SHIP_NOT_DOCKED];
        yield 'unbekannt' => ['unknown', InvalidFleetCompositionException::class, FleetRefusal::SHIP_NOT_FOUND];
        yield 'in Handelsroute' => ['route', ShipAlreadyBoundException::class, null];
    }

    /** @param class-string<\Throwable> $exception */
    #[DataProvider('badEscorts')]
    public function test_a_bad_escort_refuses_the_start_and_changes_nothing(string $case, string $exception, ?FleetRefusal $refusal): void
    {
        $other = $this->planet(1, true);
        $free = $this->planet(2, false);
        $colony = $this->ship(ShipType::COLONY_SHIP);
        // Ein guter Begleiter zuerst, in einer Flotte: er darf sie nicht verlassen.
        [$good, $docked] = $this->mixedFleet(50);
        $bad = $this->ship(ShipType::TRANSPORT_SMALL, 20);
        $badId = $bad->getId();
        match ($case) {
            'elsewhere' => $bad->setPlanet($other),
            'building' => $bad->setFinishedAt($this->clock->now()->modify('+1 hour')),
            'flying' => $this->move($this->bus->dispatch(new CreateFleetCommand($this->player->getId(), [$bad->getId(), $this->ship(ShipType::GENERIC)->getId()])), $other),
            'unknown' => $badId = ShipId::generate(),
            'route' => $this->bus->dispatch(new CreateFixedRouteCommand($this->player->getId(), $bad->getId(), $this->home->getId(), $other->getId(), [new RouteGood(ResourceType::IRON_ORE, 10, 0)])),
        };
        $this->em->flush();
        $state = fn (): array => [
            $this->stock($this->home),
            $this->home->getResourceAmount(ResourceType::IRON_ORE),
            $colony->getPlanet(), $colony->getFleet(),
            $good->getPlanet(), $good->getFleet(), $this->cargo($good),
            $bad->getPlanet(), $bad->getFleet(), $this->cargo($bad),
            count($this->em->getRepository(Fleet::class)->findAll()),
        ];
        $before = $state();

        try {
            $this->bus->dispatch(new ColonizePlanetCommand($colony->getId(), $free->getId(), [$good->getId(), $badId]));
            self::fail('nicht abgelehnt');
        } catch (\Throwable $e) {
            self::assertInstanceOf($exception, $e);
            if ($e instanceof InvalidFleetCompositionException) {
                self::assertSame($refusal, $e->refusal);
            }
        }
        self::assertSame($before, $state());
        self::assertSame($docked, $good->getFleet());
    }

    /** Das Kolonieschiff wartet mit Begleiter (10 Fracht) an einem leeren Stopp. @return array{Ship, Ship, Fleet, Planet} */
    private function waitingColonyFlight(): array
    {
        $stop = $this->planet(2, true);
        $free = $this->planet(4, false);
        $colony = $this->ship(ShipType::COLONY_SHIP);
        $escort = $this->ship(ShipType::TRANSPORT_LARGE, 10);
        $fleet = $this->bus->dispatch(new ColonizePlanetCommand($colony->getId(), $free->getId(), [$escort->getId()]));
        $this->setTankStock($stop, 0);
        $this->arrive($fleet);
        self::assertTrue($fleet->isWaitingAtStopover());

        return [$colony, $escort, $fleet, $stop];
    }

    private function destroy(Fleet $fleet, Ship $ship): void
    {
        $fleet->detachShip($ship);
        $this->em->remove($ship);
        $this->em->flush();
    }

    /** @return list<int> Wasser, Nahrung, Sauerstoff in diesen Lagern und allen Schiffen */
    private function total(Planet ...$planets): array
    {
        $ships = $this->em->getRepository(Ship::class)->findAll();

        return array_map(static function (ResourceType $type) use ($planets, $ships): int {
            $sum = 0;
            foreach ($planets as $planet) {
                $sum += $planet->getResourceAmount($type);
            }
            foreach ($ships as $ship) {
                $sum += $ship->getSupply($type) + $ship->getCargo()->getResource($type) + $ship->getColonySupply($type);
            }

            return $sum;
        }, Ship::TANK_RESOURCES);
    }

    /**
     * @param list<int> $amounts
     *
     * @return list<int>
     */
    private function minus(array $amounts, int $burnt): array
    {
        return array_map(static fn (int $amount): int => $amount - $burnt, $amounts);
    }

    /** @return list<int> */
    private function shownCargo(Ship $ship): array
    {
        $shown = [];
        foreach (self::getContainer()->get(FleetOverviewService::class)->forShip($ship, $this->player)->cargo as $item) {
            $shown[$item->resource->value] = $item->onBoard;
        }

        return array_map(static fn (ResourceType $type): int => $shown[$type->value] ?? 0, Ship::TANK_RESOURCES);
    }

    /** @return array{Ship, Fleet} */
    private function mixedFleet(int $cargo): array
    {
        $transport = $this->ship(ShipType::TRANSPORT_LARGE, $cargo);
        $ships = [$this->ship(ShipType::GENERIC)->getId(), $transport->getId()];

        return [$transport, $this->bus->dispatch(new CreateFleetCommand($this->player->getId(), $ships))];
    }

    private function ship(ShipType $type, int $cargo = 0): Ship
    {
        $ship = new Ship(id: ShipId::generate(), type: $type, populationAssigned: 0, cargoVolumeCapacity: 5000);
        $ship->setPlanet($this->home);
        foreach ($cargo > 0 ? Ship::TANK_RESOURCES : [] as $resource) {
            $ship->loadResourceCargo($resource, $cargo);
        }
        $this->em->persist($ship);
        $this->em->flush();

        return $ship;
    }

    private function planet(int $x, bool $own): Planet
    {
        $system = SolarSystem::generate(SolarSystemId::generate());
        $system->placeAt($x, 0);
        $planet = Planet::generatePlanet(PlanetId::generate());
        $system->addPlanet($planet);
        if ($own) {
            $this->player->claimPlanet($planet);
            foreach (['water' => 3000, 'food' => 2600, 'oxygen' => 1000, 'iron_ore' => 700, 'coal' => 100] as $resource => $amount) {
                $planet->ensureResource(ResourceType::from($resource))->setAmount($amount);
            }
        }
        $this->em->persist($system);
        $this->em->persist($planet);
        $this->em->flush();
        if (!$own) {
            $this->explore($this->player, $planet->getSolarSystem());
        }

        return $planet;
    }

    private function setTankStock(Planet $planet, int $amount): void
    {
        foreach (Ship::TANK_RESOURCES as $type) {
            $planet->ensureResource($type)->setAmount($amount);
        }
        $this->em->flush();
    }

    private function preview(Fleet $fleet, Planet $target): \App\Fleet\ValueObject\FlightRoute
    {
        return self::getContainer()->get(MoveFleetCommandService::class)->preview($fleet->getId(), $target->getId());
    }

    private function move(Fleet $fleet, Planet $target): void
    {
        $this->bus->dispatch(new MoveFleetCommand($fleet->getId(), $target->getId()));
    }

    private function arrive(Fleet $fleet): void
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

    /** @return list<int> */
    private function cargo(Ship $ship): array
    {
        return array_map($ship->getCargo()->getResource(...), Ship::TANK_RESOURCES);
    }

    /** @return list<int> */
    private function stock(Planet $planet): array
    {
        return array_map($planet->getResourceAmount(...), Ship::TANK_RESOURCES);
    }
}
