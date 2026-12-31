<?php

declare(strict_types=1);

namespace App\Tests\Stargate;

use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Fleet\Command\CreateFleetCommand;
use App\Fleet\Command\MoveFleetCommand;
use App\Fleet\Model\Fleet;
use App\Fleet\Service\FleetRouteService;
use App\Fleet\Service\FlightPlanner;
use App\GameState\Service\FleetOverviewService;
use App\GameState\ValueObject\DurationLabel;
use App\Planet\Model\Planet;
use App\Planet\Service\PlayerPlanetCapCalculator;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Research\Model\PlayerResearch;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Command\BuildShipCommand;
use App\Ship\Model\Ship;
use App\Ship\Service\ShipCargoVolumeConfig;
use App\Ship\ValueObject\ShipClass;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Stargate\Model\Stargate;
use App\Stargate\ValueObject\StargateId;
use App\Tests\Integration\IntegrationTestCase;
use DateTimeImmutable;

/** T-279: Was die drei Stufen bringen. */
final class StargateBonusTest extends IntegrationTestCase
{
    use StargateWorld;

    private AdjustableClock $clock;
    private Planet $colony;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $this->home = $this->player->getPlanets()->first();
        $this->colony = $this->secondPlanet();
    }

    // --- AC 5 ----------------------------------------------------------------

    public function test_stage_one_adds_one_planet_slot_with_and_without_logistics(): void
    {
        $cap = self::getContainer()->get(PlayerPlanetCapCalculator::class);
        self::assertSame(5, $cap->compute($this->player));
        $this->start(1);
        self::assertSame(5, $cap->compute($this->player), 'eine begonnene Stufe bringt noch nichts');

        $this->grant($this->home, ResourceType::STEEL, 1000);
        $this->tick();
        self::assertSame(6, $cap->compute($this->player));

        $logistics = PlayerResearch::generate($this->player, 'logistics_1', 1);
        $this->em->persist($logistics);
        $this->em->flush();
        self::assertSame(7, $cap->compute($this->player));
        $this->em->remove($logistics);
        $this->em->persist(PlayerResearch::generate($this->otherPlayer(), 'logistics_1', 3));
        $this->em->flush();
        $this->em->persist(PlayerResearch::generate($this->player, 'logistics_1', 3));
        $this->em->flush();
        self::assertSame(9, $cap->compute($this->player));
    }

    public function test_another_players_gate_gives_nothing(): void
    {
        $this->completeUpTo(3);

        self::assertSame(5, self::getContainer()->get(PlayerPlanetCapCalculator::class)->compute($this->otherPlayer()));
    }

    // --- AC 6 ----------------------------------------------------------------

    public function test_stage_two_enlarges_the_three_transports_and_no_other_ship(): void
    {
        $this->completeUpTo(1);
        $config = new ShipCargoVolumeConfig();
        $ships = [];
        foreach (ShipType::cases() as $type) {
            $ships[$type->value] = $this->ship($type, $config->getCargoVolume($type));
        }
        $combat = [];
        foreach (ShipClass::cases() as $class) {
            $ship = new Ship(ShipId::generate(), ShipType::GENERIC, 0, cargoVolumeCapacity: $config->getCargoVolume(ShipType::GENERIC, $class));
            $ship->setShipClass($class);
            $ship->setPlanet($this->home);
            $this->em->persist($ship);
            $combat[$class->value] = [$ship, $ship->getCargoVolumeCapacity()];
        }
        $unfinished = $this->ship(ShipType::TRANSPORT_SMALL, 200);
        $unfinished->setFinishedAt($this->clock->now()->modify('+1 day'));
        $flying = $this->ship(ShipType::TRANSPORT_LARGE, 2000);
        $foreign = new Ship(ShipId::generate(), ShipType::TRANSPORT_SMALL, 0, cargoVolumeCapacity: 200);
        $other = $this->otherPlayer();
        $foreign->setPlanet($this->planet(5000, $other));
        $this->em->persist($foreign);
        $this->em->flush();
        $this->tank();
        $this->fly($this->fleet($flying), $this->colony);

        $this->completeUpTo(2);

        self::assertSame(250, $ships['transport_small']->getCargoVolumeCapacity());
        self::assertSame(625, $ships['transport_medium']->getCargoVolumeCapacity());
        self::assertSame(2500, $ships['transport_large']->getCargoVolumeCapacity());
        self::assertSame(250, $unfinished->getCargoVolumeCapacity());
        self::assertSame(2500, $flying->getCargoVolumeCapacity());
        self::assertSame(200, $foreign->getCargoVolumeCapacity());
        foreach ([ShipType::GENERIC, ShipType::COLONY_SHIP, ShipType::SALVAGE] as $type) {
            self::assertSame($config->getCargoVolume($type), $ships[$type->value]->getCargoVolumeCapacity(), $type->value);
        }
        self::assertNotEmpty($combat);
        foreach ($combat as $class => [$ship, $before]) {
            self::assertSame($before, $ship->getCargoVolumeCapacity(), $class);
        }
    }

    public function test_transports_built_after_stage_two_have_the_bigger_hold(): void
    {
        $this->home->getPopulation()->setCap(2000);
        $this->home->getPopulation()->grow(800);
        $this->built($this->home, BuildingType::SHIPYARD, 3);
        foreach ([ResourceType::IRON_BAR, ResourceType::ALUMINUM_ORE, ResourceType::TITANIUM_BAR] as $type) {
            $this->grant($this->home, $type, 10000);
        }
        self::assertSame(200, $this->build(ShipType::TRANSPORT_SMALL)->getCargoVolumeCapacity());

        $this->completeUpTo(2);

        self::assertSame(250, $this->build(ShipType::TRANSPORT_SMALL)->getCargoVolumeCapacity());
        self::assertSame(625, $this->build(ShipType::TRANSPORT_MEDIUM)->getCargoVolumeCapacity());
        self::assertSame(2500, $this->build(ShipType::TRANSPORT_LARGE)->getCargoVolumeCapacity());
        self::assertSame((new ShipCargoVolumeConfig())->getCargoVolume(ShipType::COLONY_SHIP), $this->build(ShipType::COLONY_SHIP)->getCargoVolumeCapacity());
    }

    // --- AC 7 ----------------------------------------------------------------

    public function test_stage_three_cuts_flight_times_to_80_percent_rounded_down(): void
    {
        $this->em->persist(PlayerResearch::generate($this->player, 'ftl_hyperdrive', 1));
        $this->home->getSolarSystem()->placeAt(1000, 1000);
        $targets = ['in system' => $this->colony, 'ein Sprung' => $this->planet(1001, $this->player), 'weit' => $this->planet(1005, $this->player)];
        $planner = self::getContainer()->get(FlightPlanner::class);
        $seconds = function () use ($targets, $planner): array {
            $all = [];
            foreach ($targets as $name => $target) {
                foreach ([0.6, 0.7, 0.9, 1.0, 1.2] as $speed) {
                    $all["$name $speed"] = $planner->flight($this->home, $target, $this->player, $speed)->seconds;
                }
            }

            return $all;
        };
        $this->completeUpTo(2);
        $before = $seconds();

        $this->completeUpTo(3);
        $after = $seconds();

        $expected = array_map(static fn (int $s): int => intdiv($s * 80, 100), $before);
        self::assertSame($expected, $after);
        // Sonst ließe sich Abrunden nicht von kaufmännischem Runden unterscheiden.
        self::assertNotEmpty(array_filter($before, static fn (int $s): bool => ($s * 80) % 100 >= 50));
    }

    public function test_preview_and_real_flight_agree_and_a_flying_fleet_keeps_its_arrival(): void
    {
        $this->em->persist(PlayerResearch::generate($this->player, 'ftl_hyperdrive', 1));
        $this->home->getSolarSystem()->placeAt(1000, 1000);
        $far = $this->planet(1002, $this->player);
        $this->completeUpTo(2);
        $this->tank();
        $early = $this->fleet($this->ship(ShipType::TRANSPORT_LARGE, 2500));
        $late = $this->fleet($this->ship(ShipType::TRANSPORT_LARGE, 2500));
        $routes = self::getContainer()->get(FleetRouteService::class);
        $preview = fn (Fleet $fleet) => $routes->routeFor($fleet, $fleet->getShips()->toArray(), $far);
        $normal = $preview($late)->seconds();
        $this->fly($early, $far);
        $arrival = $early->getArrivedAt();
        self::assertSame($normal, $arrival->getTimestamp() - $early->getDepartedAt()->getTimestamp());
        self::assertGreaterThan($this->clock->now(), $arrival);

        $this->completeUpTo(3);

        self::assertEquals($arrival, $this->em->find(Fleet::class, $early->getId())->getArrivedAt());
        $route = $preview($late);
        self::assertLessThan($normal, $route->seconds());
        self::assertSame(
            DurationLabel::fromSeconds($route->seconds()),
            self::getContainer()->get(FleetOverviewService::class)->flightPreview($player, $route)->durationLabel,
        );
        $this->fly($late, $far);
        self::assertSame($route->seconds(), $late->getArrivedAt()->getTimestamp() - $late->getDepartedAt()->getTimestamp());
    }

    private function ship(ShipType $type, int $capacity): Ship
    {
        $ship = new Ship(ShipId::generate(), $type, 0, cargoVolumeCapacity: $capacity);
        $ship->setPlanet($this->home);
        $this->em->persist($ship);
        $this->em->flush();

        return $ship;
    }

    private function build(ShipType $type): Ship
    {
        return self::getContainer()->get(CommandBusInterface::class)->dispatch(new BuildShipCommand($this->home->getId(), $type));
    }

    private function tank(): void
    {
        foreach (Ship::TANK_RESOURCES as $type) {
            $this->grant($this->home, $type, 2000);
        }
    }

    private function fleet(Ship $ship): Fleet
    {
        return self::getContainer()->get(CommandBusInterface::class)->dispatch(new CreateFleetCommand($this->player->getId(), [$ship->getId()]));
    }

    private function fly(Fleet $fleet, Planet $target): void
    {
        self::getContainer()->get(CommandBusInterface::class)->dispatch(new MoveFleetCommand($fleet->getId(), $target->getId(), fullTank: true));
    }

    private function otherPlayer(): Player
    {
        $other = new Player(PlayerId::generate());
        $this->em->persist($other);
        $this->em->flush();

        return $other;
    }

    private function planet(int $x, Player $owner): Planet
    {
        $system = SolarSystem::generate(SolarSystemId::generate());
        $system->placeAt($x, 1000);
        $planet = Planet::generatePlanet(PlanetId::generate());
        $planet->setOrbit(4);
        $system->addPlanet($planet);
        $owner->claimPlanet($planet);
        $planet->getPopulation()->grow(20);
        foreach (Ship::TANK_RESOURCES as $type) {
            $planet->ensureResource($type)->setAmount(2000);
        }
        $this->em->persist($system);
        $this->em->persist($planet);
        $this->em->flush();

        return $planet;
    }
}
