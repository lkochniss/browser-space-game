<?php

declare(strict_types=1);

namespace App\Tests\Trade\Service;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Fleet\ValueObject\FleetStatus;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetType;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Research\Model\PlayerResearch;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Exception\FlightOutOfRangeException;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Planet\KeepsEmptyColonies;
use App\Tick\Service\TimeAdvanceService;
use App\Trade\Command\CreateFixedRouteCommand;
use App\Trade\Model\TradeRoute;
use App\Trade\ValueObject\RouteGood;
use App\Trade\ValueObject\TradeRouteLeg;
use App\Trade\ValueObject\TradeRouteStatus;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

/** T-358: Die Route nimmt den Vorrat für den Rückflug mit, und kein Schiff bleibt für immer stehen. */
final class RoundTripSuppliesTest extends IntegrationTestCase
{
    use KeepsEmptyColonies;
    private const TICK = 900;
    private const DAY = 96;

    private CommandBusInterface $bus;
    private PlayerId $playerId;

    protected function setUp(): void
    {
        parent::setUp();
        self::keepEmptyColonies();
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
        $this->playerId = self::getContainer()->get(DemoSession::class)->reset()->getId();
        $this->em->persist(PlayerResearch::generate($this->player(), 'ftl_hyperdrive', 1));
        $this->home()->getSolarSystem()->placeAt(10, 10);
        // Leere Systeme als Sprungbretter: der Hyperraum-Antrieb schafft 2 Schritte.
        foreach ([11, 12, 13] as $x) {
            $system = new SolarSystem(SolarSystemId::generate(), 'Leer ' . $x);
            $system->placeAt($x, 10);
            $this->em->persist($system);
        }
        $this->em->flush();
    }

    /** @return iterable<string, array{int, ResourceType}> */
    public static function distances(): iterable
    {
        foreach ([1, 2, 3, 4] as $distance) {
            foreach ([ResourceType::IRON_BAR, ResourceType::WATER] as $good) {
                yield "$distance Schritte, $good->value" => [$distance, $good];
            }
        }
    }

    #[DataProvider('distances')]
    public function test_the_target_gives_nothing_and_no_ship_stays(int $distance, ResourceType $good): void
    {
        [$source, $target] = $this->pair($distance);
        $route = $this->route($source, $target, ShipType::TRANSPORT_MEDIUM, $good);
        $delivered = 0;
        for ($tick = 0; $tick < 3 * self::DAY; ++$tick) {
            foreach (Ship::TANK_RESOURCES as $type) {
                $this->set($source, $type, 5000);
                $this->set($target, $type, 0);
            }
            $this->set($source, $good, 5000);
            $this->set($target, $good, 0);
            $this->advance();
            foreach (Ship::TANK_RESOURCES as $type) {
                $amount = $this->fresh($target)->getResourceAmount($type);
                self::assertTrue($type === $good || $amount === 0, "$type->value am Ziel");
            }
            $delivered += $this->fresh($target)->getResourceAmount($good);
            self::assertSame(TradeRouteStatus::ACTIVE, $this->fresh($route)->getStatus(), (string) $this->fresh($route)->getPauseReason()?->value);
        }

        self::assertGreaterThan(4, $this->fresh($route)->getTripCounter());
        self::assertGreaterThan(100, $delivered);
        self::assertNull($this->fresh($route)->getBoundShip()->getFleet()->getStrandedSince());
    }

    public function test_without_room_for_cargo_the_route_is_out_of_range(): void
    {
        [$source, $target] = $this->pair(4);

        $this->expectException(FlightOutOfRangeException::class);
        $this->route($source, $target, ShipType::TRANSPORT_SMALL, ResourceType::IRON_BAR);
    }

    /** Vier Schritte in zwei Etappen: am Stopp wird getankt, und auch von dort fliegt keiner ohne den Rückflug weiter. */
    public function test_a_stopover_makes_the_far_target_reachable_and_must_cover_the_way_back(): void
    {
        [$source, $target] = $this->pair(4);
        [, $stop] = $this->pair(2);
        // T-379: Ohne Vorrat am Stopp wird die Route abgelehnt.
        foreach (Ship::TANK_RESOURCES as $type) {
            $this->set($stop, $type, 500);
        }
        $route = $this->route($source, $target, ShipType::TRANSPORT_SMALL, ResourceType::IRON_BAR);
        for ($tick = 0; $tick < self::DAY; ++$tick) {
            foreach (Ship::TANK_RESOURCES as $type) {
                $this->set($stop, $type, 500);
                $this->set($target, $type, 0);
            }
            $this->advance();
        }
        self::assertGreaterThan(1, $this->fresh($route)->getTripCounter());

        for ($tick = 0; $tick < 4 * self::DAY; ++$tick) {
            foreach (Ship::TANK_RESOURCES as $type) {
                $this->set($stop, $type, 0);
                $this->set($target, $type, 0);
            }
            $this->advance();
            $fleet = $this->fresh($route)->getBoundShip()->getFleet();
            if ($fleet->isEmergencyFlight()) {
                self::assertSame([], $fleet->getShips()->first()->getCargo()->getResources());
                self::assertEquals($source->getId(), $fleet->getDestination()?->getId() ?? $fleet->getOriginPlanet()?->getId());

                return;
            }
        }
        self::fail('Am leeren Stopp sitzt das Schiff fest');
    }

    /** Alter Spielstand: am Ziel, Tank leer, kein Vorrat an Bord. */
    public function test_a_stranded_ship_flies_home_empty_after_a_day_and_the_route_goes_on(): void
    {
        [$source, $target] = $this->pair(2);
        $route = $this->route($source, $target, ShipType::TRANSPORT_MEDIUM, ResourceType::IRON_BAR);
        $ship = $route->getBoundShip();
        $fleet = $ship->getFleet();
        $ship->setPlanet($target);
        $ship->setSupplies(0, 0, 0);
        $fleet->setOrigin($target);
        $fleet->setStatus(FleetStatus::DOCKED);
        $route->setLeg(TradeRouteLeg::AT_TARGET);
        $this->em->flush();

        $this->advance(self::DAY);
        self::assertTrue($this->fresh($route)->getBoundShip()->getFleet()->isDocked());
        $this->advance();
        $fleet = $this->fresh($route)->getBoundShip()->getFleet();
        self::assertSame([true, true, TradeRouteLeg::GOING_TO_SOURCE], [$fleet->isInTransit(), $fleet->isEmergencyFlight(), $this->fresh($route)->getCurrentLeg()]);

        $this->advance(2 * self::DAY);
        self::assertGreaterThan(2, $this->fresh($route)->getTripCounter());
    }

    /** @return array{Planet, Planet} */
    private function pair(int $distance): array
    {
        $system = new SolarSystem(SolarSystemId::generate(), 'Fern ' . $distance);
        $system->placeAt(10 + $distance, 10);
        $this->em->persist($system);
        $target = Planet::generatePlanet(PlanetId::generate(), PlanetType::TERRAN);
        $this->player()->claimPlanet($target);
        $system->addPlanet($target);
        $target->addBuilding(Building::createNewBuilding(BuildingType::SPACEPORT));
        $this->em->persist($target);
        $source = $this->home();
        if (!$source->getBuildings()->exists(static fn (int $key, Building $building): bool => $building->getType() === BuildingType::SPACEPORT)) {
            $source->addBuilding(Building::createNewBuilding(BuildingType::SPACEPORT));
        }
        $this->em->flush();
        foreach ([...Ship::TANK_RESOURCES, ResourceType::IRON_BAR] as $type) {
            $this->set($source, $type, 5000);
        }

        return [$source, $target];
    }

    private function route(Planet $source, Planet $target, ShipType $type, ResourceType $good): TradeRoute
    {
        $ship = new Ship(ShipId::generate(), $type, 0, cargoVolumeCapacity: $type === ShipType::TRANSPORT_SMALL ? 200 : 500);
        $ship->setPlanet($this->fresh($source));
        $this->em->persist($ship);
        $this->em->flush();

        return $this->bus->dispatch(new CreateFixedRouteCommand($this->playerId, $ship->getId(), $source->getId(), $target->getId(), [new RouteGood($good, 100_000, 0)], []));
    }

    private function set(Planet $planet, ResourceType $type, int $amount): void
    {
        $this->fresh($planet)->ensureResource($type)->setAmount($amount);
        $this->em->flush();
    }

    private function home(): Planet
    {
        return $this->player()->getPlanets()->filter(static fn (Planet $planet): bool => $planet->isHomePlanet())->first();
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
