<?php

declare(strict_types=1);

namespace App\Tests\Trade\Service;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Fleet\ValueObject\FleetId;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetType;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Planet\KeepsEmptyColonies;
use App\Tick\Service\TimeAdvanceService;
use App\Trade\Command\CreateFixedRouteCommand;
use App\Trade\Model\TradeRoute;
use App\Trade\Service\CreateTradeRouteCommandService;
use App\Trade\ValueObject\RouteGood;
use App\Trade\ValueObject\TradeRouteId;
use App\Trade\ValueObject\TradeRouteLeg;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-359: Vorgabe des Mindestbestands = Minimum aus Tagesbedarf (96 Ticks) und halber Lagergrenze der Quelle, abgerundet.
 *
 * Grundlager: Wasser 2.100, Nahrung 2.100, Sauerstoff 3.333. Bedarf je Tag: 50 Einwohner 480, 300 Einwohner 2.880.
 */
final class DefaultReserveTest extends IntegrationTestCase
{
    use KeepsEmptyColonies;

    private const TICK = 900;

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

    /** @return iterable<string, array{PlanetType, int, ResourceType, int}> */
    public static function defaults(): iterable
    {
        yield '50 Einwohner, Wasser: Bedarf unter dem Deckel' => [PlanetType::TERRAN, 50, ResourceType::WATER, 480];
        yield '300 Einwohner, Wasser: halbes Grundlager' => [PlanetType::TERRAN, 300, ResourceType::WATER, 1050];
        yield '300 Einwohner, Nahrung: halbes Grundlager' => [PlanetType::TERRAN, 300, ResourceType::FOOD, 1050];
        yield '50 Einwohner, Sauerstoff ohne Atemluft' => [PlanetType::GAS_GIANT, 50, ResourceType::OXYGEN, 480];
        yield '300 Einwohner, Sauerstoff ohne Atemluft' => [PlanetType::GAS_GIANT, 300, ResourceType::OXYGEN, 1666];
        yield '300 Einwohner, Sauerstoff mit Atemluft' => [PlanetType::TERRAN, 300, ResourceType::OXYGEN, 0];
        yield '300 Einwohner, kein Versorger' => [PlanetType::TERRAN, 300, ResourceType::IRON_BAR, 0];
    }

    #[DataProvider('defaults')]
    public function test_the_default_is_the_smaller_of_a_day_and_half_the_limit(PlanetType $type, int $people, ResourceType $good, int $expected): void
    {
        $source = $this->planet($type, $people);
        $route = $this->route($source, $this->planet(), [new RouteGood($good, 100)]);

        self::assertSame($expected, $route->getOutboundGoods()[0]->reserve);
    }

    /** @return iterable<string, array{int, int, int, int}> */
    public static function directions(): iterable
    {
        yield 'große Quelle, kleines Ziel' => [300, 50, 1050, 480];
        yield 'kleine Quelle, großes Ziel' => [50, 300, 480, 1050];
    }

    /** Die Rückfracht wird am Ziel geladen: dort zählen Einwohner und Lagergrenze. */
    #[DataProvider('directions')]
    public function test_each_direction_uses_the_planet_it_loads_on(int $atSource, int $atTarget, int $outbound, int $return): void
    {
        $route = $this->route(
            $this->planet(people: $atSource),
            $this->planet(people: $atTarget),
            [new RouteGood(ResourceType::FOOD, 100)],
            [new RouteGood(ResourceType::WATER, 100)],
        );

        self::assertSame([$outbound, $return], [$route->getOutboundGoods()[0]->reserve, $route->getReturnGoods()[0]->reserve]);
    }

    /** 33 % von 2.100 sind 693, die Hälfte abgerundet 346. 0 % ergibt 0. */
    public function test_the_cap_follows_the_own_limit_of_each_planet_and_rounds_down(): void
    {
        $source = $this->planet(people: 300);
        $source->setStorageLimitPercent(ResourceType::WATER, 33);
        $target = $this->planet(people: 300);
        $target->setStorageLimitPercent(ResourceType::FOOD, 0);
        $this->em->flush();

        $route = $this->route($source, $target, [new RouteGood(ResourceType::WATER, 100)], [new RouteGood(ResourceType::FOOD, 100)]);

        self::assertSame([346, 0], [$route->getOutboundGoods()[0]->reserve, $route->getReturnGoods()[0]->reserve]);
    }

    /** Eigene Eingaben bleiben, auch 0 und über dem Deckel. */
    public function test_an_entered_reserve_stays_as_it_is(): void
    {
        $route = $this->route(
            $this->planet(people: 300),
            $this->planet(people: 300),
            [new RouteGood(ResourceType::WATER, 100, 0), new RouteGood(ResourceType::FOOD, 100, 2000)],
            [new RouteGood(ResourceType::OXYGEN, 100, 7)],
        );

        self::assertSame([0, 2000], array_map(static fn (RouteGood $good): ?int => $good->reserve, $route->getOutboundGoods()));
        self::assertSame(7, $route->getReturnGoods()[0]->reserve);
    }

    /** @return iterable<string, array{?int, int}> */
    public static function dailyReserves(): iterable
    {
        yield 'Vorgabe' => [null, 1050];
        yield 'eingegeben 0' => [0, 0];
        yield 'eingegeben über dem Deckel' => [1500, 1500];
    }

    #[DataProvider('dailyReserves')]
    public function test_a_route_with_a_daily_amount_is_capped_too(?int $entered, int $expected): void
    {
        $source = $this->planet(people: 300);
        $ship = $this->ship($source);

        $route = self::getContainer()->get(CreateTradeRouteCommandService::class)->createDaily(
            $this->playerId,
            $ship->getId(),
            $source->getId(),
            $this->planet()->getId(),
            new RouteGood(ResourceType::WATER, 100, $entered),
            null,
            $this->clock->now(),
            TradeRouteId::generate(),
            FleetId::generate(),
        );

        self::assertSame($expected, $route->getOutboundGoods()[0]->reserve);
    }

    public function test_a_route_from_a_colony_of_300_with_a_full_basic_storage_departs(): void
    {
        $source = $this->planet(people: 300);
        foreach (Ship::TANK_RESOURCES as $type) {
            $source->ensureResource($type)->setAmount($source->getStorageLimitQuantity($type, $this->clock->now()));
        }
        $this->em->flush();
        self::assertSame(2100, $source->getResourceAmount(ResourceType::WATER));
        $route = $this->route($source, $this->planet(), [new RouteGood(ResourceType::WATER, 100_000)]);

        self::getContainer()->get(TimeAdvanceService::class)->advance($this->playerId, self::TICK);

        $route = $this->fresh($route);
        self::assertSame(TradeRouteLeg::GOING_TO_TARGET, $route->getCurrentLeg());
        self::assertGreaterThan(0, $route->getBoundShip()->getCargo()->getResource(ResourceType::WATER));
    }

    private function player(): Player
    {
        return $this->em->find(Player::class, $this->playerId);
    }

    private function planet(PlanetType $type = PlanetType::TERRAN, int $people = 0): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate(), $type);
        $home = $this->player()->getPlanets()->first()->getSolarSystem();
        $this->player()->claimPlanet($planet);
        $home->addPlanet($planet);
        $planet->addBuilding(Building::createNewBuilding(BuildingType::SPACEPORT));
        $planet->getPopulation()->setCap(1000);
        $planet->getPopulation()->grow($people);
        $this->em->persist($planet);
        $this->em->flush();
        self::assertSame($people, $planet->getPopulation()->getTotal());

        return $planet;
    }

    private function ship(Planet $planet): Ship
    {
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_MEDIUM, 0, cargoVolumeCapacity: 500);
        $ship->setPlanet($planet);
        $this->em->persist($ship);
        $this->em->flush();

        return $ship;
    }

    /**
     * @param list<RouteGood> $outbound
     * @param list<RouteGood> $return
     */
    private function route(Planet $source, Planet $target, array $outbound, array $return = []): TradeRoute
    {
        $ship = $this->ship($source);

        return $this->bus->dispatch(new CreateFixedRouteCommand($this->playerId, $ship->getId(), $source->getId(), $target->getId(), $outbound, $return));
    }
}
