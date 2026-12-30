<?php

declare(strict_types=1);

namespace App\Tests\Fleet\Service;

use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Fleet\Command\CreateFleetCommand;
use App\Fleet\Command\MoveFleetCommand;
use App\Fleet\Exception\RouteUnavailableException;
use App\Fleet\Model\Fleet;
use App\Fleet\Service\FleetArrivalService;
use App\Fleet\Service\MoveFleetCommandService;
use App\Fleet\ValueObject\FlightRoute;
use App\Fleet\ValueObject\RouteName;
use App\Planet\Command\AbortColonyFlightCommand;
use App\Planet\Command\ColonizePlanetCommand;
use App\Planet\Model\Planet;
use App\Planet\Service\ColonizePlanetCommandService;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Research\Model\PlayerResearch;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\IntegrationTestCase;
use DateTimeImmutable;

/**
 * T-332: Routen zur Wahl. A und B liegen im selben System auf halbem Weg, A außen (schnell, wenig Vorrat), B innen (langsam, viel).
 */
final class RouteChoiceTest extends IntegrationTestCase
{
    private CommandBusInterface $bus;
    private AdjustableClock $clock;
    private Player $player;
    private Planet $home;
    private Planet $a;
    private Planet $b;
    private Planet $target;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->player = new Player(PlayerId::generate());
        $this->em->persist($this->player);
        $this->home = $this->planet($this->system(0), 4, 3000);
        (new StockLedger())->growPopulation($this->home, 100);
        foreach ([ResourceType::IRON_ORE, ResourceType::COAL] as $type) {
            $this->home->ensureResource($type)->setAmount(3000);
        }
        $middle = $this->system(2);
        $this->a = $this->planet($middle, 6, 250);
        $this->b = $this->planet($middle, 2, 900);
        $this->target = $this->planet($this->system(4), 4, 0);
        $this->em->persist(PlayerResearch::generate($this->player, 'ftl_hyperdrive', 1));
        $this->em->flush();
    }

    public function test_both_stops_are_suggested_with_the_amounts_the_fleet_then_really_refuels(): void
    {
        $fleet = $this->fleet();

        [$fast, $rich] = $routes = $this->suggestions($fleet);

        self::assertCount(2, $routes);
        self::assertSame([$this->a], $fast->stops());
        self::assertSame([RouteName::FASTEST, RouteName::FEWEST_STOPS], $fast->names);
        self::assertSame([$this->b], $rich->stops());
        self::assertSame([RouteName::SURPLUS], $rich->names);
        self::assertGreaterThan($fast->seconds(), $rich->seconds());

        $this->move($fleet, $this->target, [$this->b]);
        $this->arriveLeg($fleet);

        $refueled = 900 - $this->b->getResourceAmount(ResourceType::WATER);
        self::assertGreaterThan(0, $refueled);
        self::assertSame($refueled, $rich->refuels[0]->amounts['water']);
        self::assertSame(900 - $refueled, $rich->surplus());
        self::assertSame($this->target, $fleet->getTargetPlanet());
        self::assertFalse($fleet->isRouteChanged());
        $this->arriveLeg($fleet);
        self::assertTrue($fleet->isDocked());
        self::assertSame($this->target, $fleet->getOriginPlanet());
        self::assertNull($fleet->getRouteStops());
    }

    public function test_the_chosen_stops_survive_the_search_at_each_stop(): void
    {
        $fleet = $this->fleet();
        // Ohne Wahl ginge es ab B direkt zum Ziel.
        $this->move($fleet, $this->target, [$this->b, $this->a]);
        $this->em->flush();
        self::assertSame([(string) $this->a->getId()], $fleet->getRouteStops());

        $this->arriveLeg($fleet);

        self::assertSame($this->a, $fleet->getTargetPlanet());
        self::assertSame([], $fleet->getRouteStops());
        $this->arriveLeg($fleet);
        self::assertSame($this->target, $fleet->getTargetPlanet());
        self::assertFalse($fleet->isRouteChanged());
    }

    public function test_a_lost_chosen_stop_makes_the_fleet_take_another_route_and_keeps_the_notice_until_the_next_start(): void
    {
        $fleet = $this->fleet();
        $this->move($fleet, $this->target, [$this->b, $this->a]);
        $this->lose($this->a);

        $this->arriveLeg($fleet);

        self::assertSame($this->target, $fleet->getTargetPlanet());
        self::assertTrue($fleet->isRouteChanged());
        self::assertNull($fleet->getRouteStops());
        $this->arriveLeg($fleet);
        self::assertTrue($fleet->isDocked());
        self::assertTrue($fleet->isRouteChanged());
        foreach (Ship::TANK_RESOURCES as $type) {
            $this->target->ensureResource($type)->setAmount(1000);
        }
        $this->move($fleet, $this->b, null);
        self::assertFalse($fleet->isRouteChanged());
    }

    public function test_impossible_choices_are_refused_and_change_nothing(): void
    {
        $fleet = $this->fleet();
        $free = $this->planet($this->system(3), 4, 0, false);

        foreach ([[], [$free], [$this->a, $this->a], [$this->home], [$this->target]] as $stops) {
            try {
                $this->move($fleet, $this->target, $stops);
                self::fail('Hätte abgelehnt werden müssen');
            } catch (RouteUnavailableException) {
            }
            self::assertTrue($fleet->isDocked());
            self::assertSame(0, $fleet->getShips()->first()->getTankTicks());
            self::assertSame(3000, $this->home->getResourceAmount(ResourceType::WATER));
        }
    }

    public function test_a_colony_ship_gets_only_supplied_routes(): void
    {
        $free = $this->planet($this->system(4), 4, 0, false);
        $ship = new Ship(ShipId::generate(), ShipType::COLONY_SHIP, 0);
        $ship->setPlanet($this->home);
        $this->em->persist($ship);
        $this->em->flush();
        $colonize = self::getContainer()->get(ColonizePlanetCommandService::class);
        $stops = static fn (array $routes): array => array_map(static fn (FlightRoute $route): array => $route->stops(), $routes);
        self::assertSame([[$this->a], [$this->b]], $stops($colonize->suggestions($ship->getId(), $free->getId())));

        $this->stock($this->a, 0);
        // Über A nach B ist schneller als B allein: ein Halt ohne Tanken braucht keinen Vorrat.
        self::assertSame([[$this->a, $this->b], [$this->b]], $stops($colonize->suggestions($ship->getId(), $free->getId())));
        try {
            $this->bus->dispatch(new ColonizePlanetCommand($ship->getId(), $free->getId(), [], [$this->a->getId()]));
            self::fail('Hätte abgelehnt werden müssen');
        } catch (RouteUnavailableException) {
            self::assertNull($ship->getFleet());
        }

    }

    /** Über A und den Zielplaneten bei 4 oder A und C zum freien Planeten bei 6. */
    public function test_a_colony_ship_leaves_a_chosen_stop_that_ran_dry_only_for_a_supplied_route(): void
    {
        $free = $this->planet($this->system(6), 4, 0, false);
        $this->stock($this->target, 500);
        $c = $this->planet($this->system(4, 2), 1, 500);
        // Das Planeten-Limit ließe sonst keine Kolonie zu.
        $this->lose($this->b);
        foreach ([false, true] as $alternative) {
            $ship = new Ship(ShipId::generate(), ShipType::COLONY_SHIP, 0);
            $ship->setPlanet($this->home);
            $this->em->persist($ship);
            $this->stock($this->home, 5000);
            $this->stock($this->a, 500);
            $this->stock($this->target, 500);
            $this->stock($c, $alternative ? 500 : 0);
            $fleet = $this->bus->dispatch(new ColonizePlanetCommand($ship->getId(), $free->getId(), [], [$this->a->getId(), $this->target->getId()]));
            $this->stock($this->target, 0);

            $this->arriveLeg($fleet);

            self::assertSame($alternative ? $c : $this->target, $fleet->getTargetPlanet());
            self::assertSame($alternative, $fleet->isRouteChanged());
            if (!$alternative) {
                $this->arriveLeg($fleet);
                self::assertTrue($fleet->isWaitingAtStopover());
                $this->bus->dispatch(new AbortColonyFlightCommand($this->player->getId(), $fleet->getId()));
                self::assertTrue($ship->getPlanet()?->isOwnedBy($this->player));
            }
        }
    }

    /** A hat keinen Sauerstoff: erst die Fracht des Begleiters macht den Weg nur über A möglich. */
    public function test_a_colony_flight_with_an_escort_flies_the_chosen_route(): void
    {
        $free = $this->planet($this->system(4), 4, 0, false);
        $this->a->ensureResource(ResourceType::OXYGEN)->setAmount(0);
        // Mit zwei Schiffen reichen 3000 nicht für den längeren Weg über B und die Vorräte der Kolonie.
        $this->stock($this->home, 5000);
        $ship = new Ship(ShipId::generate(), ShipType::COLONY_SHIP, 0);
        // Schneller als das Kolonieschiff: ein träger Begleiter machte den Weg über B zu lang für dessen Tank.
        $escort = new Ship(ShipId::generate(), ShipType::TRANSPORT_MEDIUM, 0, cargoVolumeCapacity: 200);
        $escort->loadResourceCargo(ResourceType::OXYGEN, 150);
        foreach ([$ship, $escort] as $member) {
            $member->setPlanet($this->home);
            $this->em->persist($member);
        }
        $this->em->flush();
        $colonize = self::getContainer()->get(ColonizePlanetCommandService::class);
        $stops = static fn (array $routes): array => array_map(static fn (FlightRoute $route): array => $route->stops(), $routes);
        self::assertNotContains([$this->a], $stops($colonize->suggestions($ship->getId(), $free->getId())));
        self::assertSame([[$this->a], [$this->b]], $stops($colonize->suggestions($ship->getId(), $free->getId(), [$escort->getId()])));
        try {
            $this->bus->dispatch(new ColonizePlanetCommand($ship->getId(), $free->getId(), [], [$this->a->getId()]));
            self::fail('Ohne Begleiter hätte abgelehnt werden müssen');
        } catch (RouteUnavailableException) {
            self::assertNull($ship->getFleet());
        }

        $fleet = $this->bus->dispatch(new ColonizePlanetCommand($ship->getId(), $free->getId(), [$escort->getId()], [$this->a->getId()]));

        self::assertSame($fleet, $escort->getFleet());
        self::assertSame($this->a, $fleet->getTargetPlanet());
        self::assertSame([], $fleet->getRouteStops());
        $this->arriveLeg($fleet);
        self::assertSame($free, $fleet->getTargetPlanet());
        self::assertFalse($fleet->isRouteChanged());
    }

    /** @return iterable<string, array{bool}> */
    public static function withAndWithoutChoice(): iterable
    {
        yield 'mit Wahl' => [true];
        yield 'ohne Wahl' => [false];
    }

    /** B geht auf dem Hinflug verloren: dort gibt es nichts zu tanken, die Flotte weicht auf einen eigenen Planeten aus. */
    #[\PHPUnit\Framework\Attributes\DataProvider('withAndWithoutChoice')]
    public function test_a_retreat_from_a_lost_stop_reports_only_a_dropped_choice(bool $chosen): void
    {
        // Ohne Vorrat an A führt die schnellste Route auch ohne Wahl über B.
        if (!$chosen) {
            $this->lose($this->a);
        }
        $fleet = $this->fleet();
        $this->move($fleet, $this->target, $chosen ? [$this->b] : null);
        self::assertSame($this->b, $fleet->getTargetPlanet());
        if ($chosen) {
            $this->lose($this->a);
        }
        $this->lose($this->b);

        $this->arriveLeg($fleet);

        self::assertNull($fleet->getRouteDestination());
        self::assertNotSame($this->target, $fleet->getTargetPlanet());
        self::assertTrue($fleet->getTargetPlanet()?->isOwnedBy($this->player));
        self::assertSame($chosen, $fleet->isRouteChanged());
    }

    public function test_a_route_to_a_rim_is_chosen_and_flown(): void
    {
        $rim = $this->target->getSolarSystem();
        $fleet = $this->fleet();
        $service = self::getContainer()->get(MoveFleetCommandService::class);

        $routes = $service->suggestions($fleet->getId(), $rim->getId());

        self::assertSame([[$this->a], [$this->b]], array_map(static fn (FlightRoute $route): array => $route->stops(), $routes));
        $this->bus->dispatch(new MoveFleetCommand($fleet->getId(), $rim->getId(), stops: [$this->b->getId()]));
        self::assertSame($this->b, $fleet->getTargetPlanet());
        $this->arriveLeg($fleet);
        $this->arriveLeg($fleet);
        self::assertTrue($fleet->isAtRim());
        self::assertSame($rim, $fleet->getOrigin());
        self::assertFalse($fleet->isRouteChanged());
    }

    /** Vom Rand bei 4 sind es 4 Schritte nach Hause, also über A oder B. Am Rand wird nicht getankt, die Fracht hilft. */
    public function test_a_route_from_a_rim_is_chosen_and_flown(): void
    {
        $rim = $this->target->getSolarSystem();
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_LARGE, 0, cargoVolumeCapacity: 200);
        foreach (Ship::TANK_RESOURCES as $type) {
            $ship->loadResourceCargo($type, 60);
        }
        $ship->setPlanet($this->home);
        $this->em->persist($ship);
        $this->em->flush();
        $fleet = $this->bus->dispatch(new CreateFleetCommand($this->player->getId(), [$ship->getId()]));
        $this->bus->dispatch(new MoveFleetCommand($fleet->getId(), $rim->getId(), true, [$this->a->getId()]));
        $this->arriveLeg($fleet);
        $this->arriveLeg($fleet);
        self::assertTrue($fleet->isAtRim());
        $service = self::getContainer()->get(MoveFleetCommandService::class);

        $routes = $service->suggestions($fleet->getId(), $this->home->getId());

        self::assertSame([[$this->a], [$this->b]], array_map(static fn (FlightRoute $route): array => $route->stops(), $routes));
        $this->move($fleet, $this->home, [$this->b]);
        self::assertSame($this->b, $fleet->getTargetPlanet());
        $this->arriveLeg($fleet);
        $this->arriveLeg($fleet);
        self::assertSame($this->home, $fleet->getOriginPlanet());
        self::assertFalse($fleet->isRouteChanged());
    }

    public function test_a_dry_stop_says_that_the_fleet_waits_and_never_has_the_largest_surplus(): void
    {
        $this->stock($this->a, 3);

        [$fast, $rich] = $this->suggestions($this->fleet());

        self::assertTrue($fast->refuels[0]->isShort());
        self::assertSame(['water' => 3, 'food' => 3, 'oxygen' => 3], $fast->refuels[0]->amounts);
        self::assertSame([$this->b], $rich->stops());
        self::assertFalse($rich->refuels[0]->isShort());
    }

    /** Neun Planeten nebeneinander: die Suche bleibt klein. */
    public function test_many_neighbouring_planets_are_searched_quickly(): void
    {
        foreach (range(1, 7) as $orbit) {
            $this->planet($this->a->getSolarSystem(), $orbit, 1000 + $orbit);
        }
        $fleet = $this->fleet(4);
        $start = microtime(true);

        $routes = $this->suggestions($fleet);

        self::assertLessThan(3.0, microtime(true) - $start);
        self::assertLessThanOrEqual(3, count($routes));
    }

    /** @return non-empty-list<FlightRoute> */
    private function suggestions(Fleet $fleet): array
    {
        return self::getContainer()->get(MoveFleetCommandService::class)->suggestions($fleet->getId(), $this->target->getId());
    }

    /** @param list<Planet>|null $stops */
    private function move(Fleet $fleet, Planet $target, ?array $stops): void
    {
        $this->bus->dispatch(new MoveFleetCommand(
            $fleet->getId(),
            $target->getId(),
            stops: $stops === null ? null : array_map(static fn (Planet $stop): PlanetId => $stop->getId(), $stops),
        ));
    }

    private function arriveLeg(Fleet $fleet): void
    {
        $this->clock->reset($fleet->getArrivedAt());
        self::getContainer()->get(FleetArrivalService::class)->resolveArrivedFleets();
    }

    private function fleet(int $size = 1): Fleet
    {
        $ids = [];
        for ($i = 0; $i < $size; ++$i) {
            $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_LARGE, 0);
            $ship->setPlanet($this->home);
            $this->em->persist($ship);
            $ids[] = $ship->getId();
        }
        $this->em->flush();

        return $this->bus->dispatch(new CreateFleetCommand($this->player->getId(), $ids));
    }

    private function system(int $x, int $y = 0): SolarSystem
    {
        $system = SolarSystem::generate(SolarSystemId::generate());
        $system->placeAt($x, $y);
        $this->em->persist($system);

        return $system;
    }

    private function planet(SolarSystem $system, int $orbit, int $stock, bool $own = true): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        $planet->setOrbit($orbit);
        $system->addPlanet($planet);
        if ($own) {
            $this->player->claimPlanet($planet);
        }
        $this->stock($planet, $stock);
        $this->em->persist($planet);
        $this->em->flush();
        if (!$own) {
            $this->explore($this->player, $planet->getSolarSystem());
        }

        return $planet;
    }

    private function lose(Planet $planet): void
    {
        $this->player->getPlanets()->removeElement($planet);
        $planet->setPlayer(null);
        $this->em->flush();
    }

    private function stock(Planet $planet, int $amount): void
    {
        foreach (Ship::TANK_RESOURCES as $type) {
            $planet->ensureResource($type)->setAmount($amount);
        }
        $this->em->flush();
    }
}
