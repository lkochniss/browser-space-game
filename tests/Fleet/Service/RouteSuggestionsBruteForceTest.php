<?php

declare(strict_types=1);

namespace App\Tests\Fleet\Service;

use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Fleet\Command\CreateFleetCommand;
use App\Fleet\Command\MoveFleetCommand;
use App\Fleet\Model\Fleet;
use App\Fleet\Service\FleetArrivalService;
use App\Fleet\Service\FlightRouter;
use App\Fleet\Service\MoveFleetCommandService;
use App\Fleet\ValueObject\FlightRoute;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Research\Model\PlayerResearch;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\Service\ShipTankService;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\IntegrationTestCase;
use DateTimeImmutable;
use DomainException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-332: Die Vorschläge gegen alle Reihenfolgen von vier Stopps auf Zufallskarten, und die gezeigten Tankmengen gegen den Flug.
 */
final class RouteSuggestionsBruteForceTest extends IntegrationTestCase
{
    private Player $player;

    /** @return iterable<int, array{int}> */
    public static function seeds(): iterable
    {
        foreach (range(1, 40) as $seed) {
            yield $seed => [$seed];
        }
    }

    #[DataProvider('seeds')]
    public function test_the_suggestions_match_a_brute_force_search(int $seed): void
    {
        mt_srand($seed);
        $container = self::getContainer();
        $bus = $container->get(CommandBusInterface::class);
        $clock = $container->get(AdjustableClock::class);
        $clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->player = new Player(PlayerId::generate());
        $this->em->persist($this->player);
        $this->em->persist(PlayerResearch::generate($this->player, 'ftl_hyperdrive', 1));

        $home = $this->planet(0, 0, 5000);
        $stops = [];
        for ($i = 0; $i < 4; ++$i) {
            $stops[] = $this->planet(mt_rand(1, 5), mt_rand(-2, 2), mt_rand(0, 1) ? mt_rand(0, 120) : mt_rand(100, 900));
        }
        $target = $this->planet(mt_rand(4, 7), 0, 0);
        $ids = [];
        foreach (range(1, mt_rand(1, 2)) as $ignored) {
            $type = [ShipType::TRANSPORT_LARGE, ShipType::SALVAGE, ShipType::TRANSPORT_SMALL][mt_rand(0, 2)];
            $ship = new Ship(ShipId::generate(), $type, 0, cargoVolumeCapacity: 500);
            $ship->setPlanet($home);
            if ($ship->isTransport() && mt_rand(0, 1)) {
                foreach (Ship::TANK_RESOURCES as $resource) {
                    $ship->loadResourceCargo($resource, mt_rand(5, 60));
                }
            }
            $this->em->persist($ship);
            $ids[] = $ship->getId();
        }
        $this->em->flush();
        $fleet = $bus->dispatch(new CreateFleetCommand($this->player->getId(), $ids));
        $service = $container->get(MoveFleetCommandService::class);

        try {
            $routes = $service->suggestions($fleet->getId(), $target->getId());
        } catch (DomainException) {
            // Auf dieser Karte gibt es keinen Flug.
            $this->addToAssertionCount(1);

            return;
        }

        self::assertSame($service->preview($fleet->getId(), $target->getId())->stops(), $routes[0]->stops());
        $this->assertBest($routes, $this->allRoutes($fleet, $home, $stops, $target));

        // Die letzte fliegen und die Tankmengen vergleichen.
        $chosen = $routes[count($routes) - 1];
        $bus->dispatch(new MoveFleetCommand(
            $fleet->getId(),
            $target->getId(),
            stops: array_map(static fn (Planet $stop): PlanetId => $stop->getId(), $chosen->stops()),
        ));
        foreach ($chosen->refuels as $refuel) {
            $before = $refuel->planet->getResourceAmount(ResourceType::WATER);
            $clock->reset($fleet->getArrivedAt());
            $container->get(FleetArrivalService::class)->resolveArrivedFleets();
            self::assertSame($refuel->planet, $fleet->getOriginPlanet());
            self::assertSame($refuel->isShort(), $fleet->isWaitingAtStopover());
            if ($refuel->isShort()) {
                return;
            }
            self::assertSame($refuel->amounts['water'], $before - $refuel->planet->getResourceAmount(ResourceType::WATER));
        }
        self::assertFalse($fleet->isRouteChanged());
    }

    /**
     * @param list<FlightRoute> $routes Vorschläge
     * @param list<FlightRoute> $all    jede machbare Route
     */
    private function assertBest(array $routes, array $all): void
    {
        $byName = [];
        foreach ($routes as $route) {
            foreach ($route->names as $name) {
                $byName[$name->value] = $route;
            }
        }
        self::assertCount(3, $byName);
        $fewest = min(array_map(static fn (FlightRoute $route): int => count($route->stops()), $all));
        self::assertCount($fewest, $byName['fewest_stops']->stops());
        self::assertEqualsWithDelta($this->fastest($all), $byName['fastest']->exactSeconds(), 0.02);
        // Höchstens 2 Stopps mehr als nötig.
        $candidates = array_filter($all, static fn (FlightRoute $route): bool => count($route->stops()) <= $fewest + 2);
        $surplus = max(array_map(static fn (FlightRoute $route): int => $route->surplus(), $candidates));
        self::assertSame($surplus, $byName['surplus']->surplus());
        $richest = array_filter($candidates, static fn (FlightRoute $route): bool => $route->surplus() === $surplus);
        self::assertEqualsWithDelta($this->fastest($richest), $byName['surplus']->exactSeconds(), 0.02);
    }

    /** @param array<FlightRoute> $routes */
    private function fastest(array $routes): float
    {
        return min(array_map(static fn (FlightRoute $route): float => $route->exactSeconds(), $routes));
    }

    /**
     * @param list<Planet> $stops
     * @param list<Planet> $way
     *
     * @return list<FlightRoute>
     */
    private function allRoutes(Fleet $fleet, Planet $home, array $stops, Planet $target, array $way = []): array
    {
        $router = self::getContainer()->get(FlightRouter::class);
        $route = $router->via($fleet->getShips(), $home, $way, $target, $this->player, $fleet->getMinSpeed());
        $all = $route === null
            ? []
            : [self::getContainer()->get(ShipTankService::class)->withSupplyUse($fleet->getShips(), $home, $this->player, $route)];
        foreach ($stops as $stop) {
            if (!in_array($stop, $way, true)) {
                array_push($all, ...$this->allRoutes($fleet, $home, $stops, $target, [...$way, $stop]));
            }
        }

        return $all;
    }

    private function planet(int $x, int $y, int $stock): Planet
    {
        $system = SolarSystem::generate(SolarSystemId::generate());
        $system->placeAt($x, $y);
        $planet = Planet::generatePlanet(PlanetId::generate());
        $planet->setOrbit(mt_rand(1, 7));
        $system->addPlanet($planet);
        $this->player->claimPlanet($planet);
        foreach (Ship::TANK_RESOURCES as $resource) {
            $planet->ensureResource($resource)->setAmount(max(0, $stock + mt_rand(-20, 20)));
        }
        $this->em->persist($system);
        $this->em->persist($planet);

        return $planet;
    }
}
