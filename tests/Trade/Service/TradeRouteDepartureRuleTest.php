<?php

declare(strict_types=1);

namespace App\Tests\Trade\Service;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\GameState\Service\RefusalText;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetType;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Research\Model\PlayerResearch;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Planet\BulkShares;
use App\Tests\Planet\KeepsEmptyColonies;
use App\Tick\Service\TimeAdvanceService;
use App\Trade\Command\CreateFixedRouteCommand;
use App\Trade\Command\PauseRouteCommand;
use App\Trade\Command\ResumeRouteCommand;
use App\Trade\Model\TradeRoute;
use App\Trade\Service\TradeRouteLoadPlanner;
use App\Trade\Service\TradeRouteProcessor;
use App\Trade\ValueObject\RouteGood;
use App\Trade\ValueObject\TradeRouteLeg;
use App\Trade\ValueObject\TradeRouteStatus;
use App\Trade\ValueObject\TradeRouteWaitReason;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

/** T-353: Eine Route fliegt ab 10 % Laderaum, spätestens einmal am Tag mit dem, was da ist. */
final class TradeRouteDepartureRuleTest extends IntegrationTestCase
{
    use KeepsEmptyColonies;
    private const TICK = 900;
    private const DAY = 96;
    private const SIZES = [
        ShipType::TRANSPORT_SMALL->value => 200,
        ShipType::TRANSPORT_MEDIUM->value => 500,
        ShipType::TRANSPORT_LARGE->value => 2000,
    ];

    private CommandBusInterface $bus;
    private AdjustableClock $clock;
    private PlayerId $playerId;

    protected function setUp(): void
    {
        parent::setUp();
        self::keepEmptyColonies();
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
        $this->playerId = self::getContainer()->get(DemoSession::class)->reset()->getId();
    }

    // --- Grenzen -----------------------------------------------------------

    /** Sauerstoff wird am Ziel geatmet und ist dort knapp: früher startete die Route damit in jedem Tick. */
    public function test_a_scarce_target_gets_small_loads_once_a_day(): void
    {
        [$source, $target] = $this->pair(PlanetType::GAS_GIANT);
        $target->getPopulation()->grow(20);
        $route = $this->route($source, $target, [new RouteGood(ResourceType::OXYGEN, 1000, 3000)]);
        $departures = [];
        for ($tick = 0; $tick < 3 * self::DAY; ++$tick) {
            // Jeden Tick 20 über Mindestbestand und Tank: 6 m³, die Grenze sind 20 m³.
            $this->fuel($source);
            $this->set($source, ResourceType::OXYGEN, 3020);
            $this->set($target, ResourceType::OXYGEN, 10);
            $this->advance();
            $departures[$this->fresh($route)->getLastDepartureAt()?->getTimestamp()] = true;
        }

        $first = array_key_first($departures);
        self::assertSame([$first, $first + self::DAY * self::TICK, $first + 2 * self::DAY * self::TICK], array_keys($departures));
        self::assertGreaterThanOrEqual(4, $this->fresh($route)->getTripCounter());
    }

    /** @return iterable<string, array{int, int, bool}> */
    public static function boundaries(): iterable
    {
        yield '10 %, gerade erst geflogen' => [20, 1, true];
        yield 'knapp darunter, 95 Ticks' => [19, 95, false];
        yield 'knapp darunter, 96 Ticks' => [19, 96, true];
        yield 'ein Stück, 96 Ticks' => [1, 96, true];
        yield 'nichts, 96 Ticks' => [0, 96, false];
        yield 'nichts, 500 Ticks' => [0, 500, false];
    }

    #[DataProvider('boundaries')]
    public function test_ten_percent_or_a_day(int $amount, int $ticksSince, bool $flies): void
    {
        [$source, $target] = $this->pair();
        $route = $this->route($source, $target, [new RouteGood(ResourceType::STEEL, 500, 0)]);
        $this->departed($route, $ticksSince - 1);
        $this->set($source, ResourceType::STEEL, $amount);

        $this->advance();

        self::assertSame($flies ? TradeRouteLeg::GOING_TO_TARGET : TradeRouteLeg::AT_SOURCE, $this->fresh($route)->getCurrentLeg());
        self::assertSame($flies ? $amount : 0, $this->fresh($route)->getBoundShip()->getCargo()->getResource(ResourceType::STEEL));
        self::assertSame($flies ? 0 : $amount, $this->fresh($source)->getResourceAmount(ResourceType::STEEL));
        $wait = self::getContainer()->get(TradeRouteProcessor::class)->waiting($this->fresh($route));
        self::assertSame(match (true) {
            $flies => null,
            $amount === 0 => TradeRouteWaitReason::NOTHING_TO_LOAD,
            default => TradeRouteWaitReason::TOO_LITTLE,
        }, $wait?->reason);
        if ($wait?->reason === TradeRouteWaitReason::TOO_LITTLE) {
            self::assertStringContainsString('ab 20 m³ oder einen Tag nach dem letzten Abflug', self::getContainer()->get(RefusalText::class)->forWaitingRoute($wait));
        }
    }

    /** Ist das ganze Ziel kleiner als 10 %, gilt keine Sonderregel. */
    public function test_a_small_target_is_refilled_once_a_day(): void
    {
        [$source, $target] = $this->pair();
        $this->set($source, ResourceType::CHIP, 50);
        $route = $this->route($source, $target, [new RouteGood(ResourceType::CHIP, 3, 0)]);
        $this->departed($route, 0);

        $this->advance(self::DAY - 1);
        self::assertSame(0, $this->fresh($target)->getResourceAmount(ResourceType::CHIP));
        $this->advance(2);
        self::assertSame(3, $this->fresh($target)->getResourceAmount(ResourceType::CHIP));
    }

    public function test_a_little_return_cargo_is_fetched_once_a_day(): void
    {
        [$source, $target] = $this->pair();
        $this->set($target, ResourceType::STEEL, 5);
        $route = $this->route($source, $target, [new RouteGood(ResourceType::CHIP, 3, 0)], [new RouteGood(ResourceType::STEEL, 500, 0)]);
        $this->departed($route, 0);

        $this->advance(self::DAY - 1);
        self::assertSame(0, $this->fresh($route)->getTripCounter());
        $this->advance(3);
        self::assertSame(5, $this->fresh($source)->getResourceAmount(ResourceType::STEEL));
    }

    public function test_the_players_pause_beats_the_daily_trip(): void
    {
        [$source, $target] = $this->pair();
        $this->set($source, ResourceType::STEEL, 5);
        $route = $this->route($source, $target, [new RouteGood(ResourceType::STEEL, 500, 0)]);
        $this->bus->dispatch(new PauseRouteCommand($route->getId()));

        $this->advance(2 * self::DAY);
        self::assertNull($this->fresh($route)->getLastDepartureAt());

        $this->bus->dispatch(new ResumeRouteCommand($route->getId()));
        $this->advance();
        self::assertSame(TradeRouteLeg::GOING_TO_TARGET, $this->fresh($route)->getCurrentLeg());
    }

    /** 9 m³ frei, drei Vorräte ohne Raumhafen am Ziel: geteilt bliebe von jedem weniger als ein Los, und das Schiff läge für immer. */
    public function test_a_small_rest_of_the_hold_takes_one_whole_lot(): void
    {
        [$source, $target] = $this->pair(PlanetType::GAS_GIANT, hasSpaceport: false);
        $this->set($source, ResourceType::IRON_ORE, 100);
        $this->set($target, ResourceType::WATER, 0);
        $this->set($target, ResourceType::FOOD, 0);
        $ship = $this->ship($source, ShipType::TRANSPORT_SMALL);
        $ship->getCargo()->loadResource(ResourceType::STEEL, 191);
        $this->em->flush();
        $route = $this->route($source, $target, array_map(
            static fn (ResourceType $type): RouteGood => new RouteGood($type, 300, 0),
            [ResourceType::WATER, ResourceType::FOOD, ResourceType::IRON_ORE],
        ), ship: $ship);

        $this->advance();

        self::assertSame(TradeRouteLeg::GOING_TO_TARGET, $this->fresh($route)->getCurrentLeg());
        $cargo = $this->fresh($route)->getBoundShip()->getCargo();
        self::assertSame([5, 0, 191], [$cargo->getResource(ResourceType::WATER), $cargo->getResource(ResourceType::FOOD), $cargo->getResource(ResourceType::STEEL)]);
    }

    // --- Matrix ------------------------------------------------------------

    /** @return iterable<string, array{int}> */
    public static function distances(): iterable
    {
        foreach ([1, 2, 3] as $distance) {
            yield "Entfernung $distance" => [$distance];
        }
    }

    /**
     * Jede Ware mal jede Frachtergröße, je Größe ein eigenes Planetenpaar. Über 8 Spieltage tröpfelt an der Quelle
     * Ware nach, von den Vorräten ist dort genug, aber am Ziel fehlen immer nur 20 Stück.
     */
    #[DataProvider('distances')]
    public function test_no_route_stands_longer_than_a_day_while_there_is_something_to_load(int $distance): void
    {
        $goods = [
            ResourceType::OXYGEN, ResourceType::FOOD, ResourceType::WATER, ResourceType::COAL, ResourceType::IRON_ORE, ResourceType::IRON_BAR, ResourceType::CHIP,
        ];
        foreach (['ftl_hyperdrive', 'ftl_warp'] as $drive) {
            $this->em->persist(PlayerResearch::generate($this->player(), $drive, 1));
        }
        $this->player()->getPlanets()->first()->getSolarSystem()->placeAt(10, 10);
        $far = new SolarSystem(SolarSystemId::generate(), 'Fern');
        $far->placeAt(10 + $distance, 10);
        $this->em->persist($far);
        $pairs = $routes = $fed = [];
        foreach (array_keys(self::SIZES) as $size) {
            [$source, $target] = $pairs[$size] = $this->pair(PlanetType::GAS_GIANT, system: $far);
            foreach ($goods as $type) {
                $isTank = in_array($type, Ship::TANK_RESOURCES, true);
                $routes["$size $type->value"] = [$this->route($source, $target, [new RouteGood($type, $isTank ? 30 : 100_000, 0)], ship: $this->ship($source, ShipType::from($size)))];
                $fed["$size $type->value"] = 0;
            }
        }
        $last = $trips = $ready = array_fill_keys(array_keys($routes), 0);
        $planner = self::getContainer()->get(TradeRouteLoadPlanner::class);
        for ($tick = 4; $tick <= 8 * self::DAY; $tick += 4) {
            foreach ($pairs as $size => [$source, $target]) {
                foreach ($goods as $type) {
                    if (in_array($type, Ship::TANK_RESOURCES, true)) {
                        $this->set($source, $type, 20_000);
                        $this->set($target, $type, 10);
                    } else {
                        $this->set($source, $type, $this->fresh($source)->getResourceAmount($type) + 1);
                        ++$fed["$size $type->value"];
                    }
                }
            }
            $this->advance(4);
            foreach ($routes as $name => [$route]) {
                $route = $this->fresh($route);
                self::assertSame(TradeRouteStatus::ACTIVE, $route->getStatus(), "$name, Tick $tick");
                $departure = $route->getLastDepartureAt()?->getTimestamp() ?? 0;
                if ($departure !== $last[$name]) {
                    $last[$name] = $departure;
                    ++$trips[$name];
                    $ready[$name] = 0;
                }
                // Lohnt es sich jetzt, ist sie nach vier Ticks weg: was nach den Routen gebucht wird, sehen sie erst dann.
                $isReady = $route->getCurrentLeg() === TradeRouteLeg::AT_SOURCE && $planner->isWorthTheTrip($route, $planner->plan($route, true, $this->clock->now()), $this->clock->now());
                $ready[$name] = $isReady ? $ready[$name] + 1 : 0;
                self::assertLessThanOrEqual(1, $ready[$name], "$name, Tick $tick: nichts hält sie auf");
            }
        }

        foreach ($routes as $name => [$route]) {
            self::assertGreaterThanOrEqual(6, $trips[$name], $name);
            [$size, $value] = explode(' ', $name);
            $type = ResourceType::from($value);
            if (!in_array($type, Ship::TANK_RESOURCES, true)) {
                [$source, $target] = $pairs[$size];
                $aboard = $this->fresh($route)->getBoundShip()->getCargo()->getResource($type);
                self::assertSame($fed[$name], $this->fresh($source)->getResourceAmount($type) + $this->fresh($target)->getResourceAmount($type) + $aboard, "$name: nichts entsteht, nichts verschwindet");
                self::assertGreaterThan(0, $this->fresh($target)->getResourceAmount($type), $name);
            }
        }
    }

    // -----------------------------------------------------------------------

    /** @return array{Planet, Planet} Quelle ohne Einwohner mit vollem Tankvorrat, Ziel mit Raumhafen */
    private function pair(PlanetType $targetType = PlanetType::TERRAN, bool $hasSpaceport = true, ?SolarSystem $system = null): array
    {
        $planets = [];
        foreach ([PlanetType::TERRAN, $targetType] as $index => $type) {
            $planet = Planet::generatePlanet(PlanetId::generate(), $type);
            BulkShares::set($planet, [ResourceType::IRON_ORE->value => 50, ResourceType::COAL->value => 50]);
            $home = $this->player()->getPlanets()->first()->getSolarSystem();
            $this->player()->claimPlanet($planet);
            ($index === 1 && $system !== null ? $system : $home)->addPlanet($planet);
            if ($index === 0 || $hasSpaceport) {
                $planet->addBuilding(Building::createNewBuilding(BuildingType::SPACEPORT));
            }
            $this->em->persist($planet);
            $planets[] = $planet;
        }
        $this->em->flush();
        foreach ($planets as $planet) {
            $this->fuel($planet);
        }

        return $planets;
    }

    private function fuel(Planet $planet): void
    {
        foreach (Ship::TANK_RESOURCES as $type) {
            $this->set($planet, $type, 500);
        }
    }

    private function ship(Planet $planet, ShipType $type): Ship
    {
        $ship = new Ship(ShipId::generate(), $type, 0, cargoVolumeCapacity: self::SIZES[$type->value]);
        $ship->setPlanet($planet);
        $this->em->persist($ship);
        $this->em->flush();

        return $ship;
    }

    /**
     * @param list<RouteGood> $outbound
     * @param list<RouteGood> $return
     */
    private function route(Planet $source, Planet $target, array $outbound, array $return = [], ?Ship $ship = null): TradeRoute
    {
        $ship ??= $this->ship($source, ShipType::TRANSPORT_SMALL);

        return $this->bus->dispatch(new CreateFixedRouteCommand($this->playerId, $ship->getId(), $source->getId(), $target->getId(), $outbound, $return));
    }

    /** Der letzte Abflug war vor so vielen Ticks, das Schiff liegt wieder am Start. */
    private function departed(TradeRoute $route, int $ticksAgo): void
    {
        $route->startOutbound($this->clock->now()->modify(sprintf('-%d seconds', $ticksAgo * self::TICK)));
        $route->setLeg(TradeRouteLeg::AT_SOURCE);
        $this->em->flush();
    }

    private function set(Planet $planet, ResourceType $type, int $amount): void
    {
        $this->fresh($planet)->ensureResource($type)->setAmount($amount);
        $this->em->flush();
    }

    private function player(): Player
    {
        return $this->em->find(Player::class, $this->playerId);
    }

    private function advance(int $ticks = 1): void
    {
        self::getContainer()->get(TimeAdvanceService::class)->advance($this->playerId, $ticks * self::TICK);
    }
}
