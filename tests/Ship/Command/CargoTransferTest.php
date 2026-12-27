<?php

declare(strict_types=1);

namespace App\Tests\Ship\Command;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Resource\Model\Resource;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Command\BuildShipCommand;
use App\Ship\Command\LoadCargoCommand;
use App\Ship\Command\UnloadCargoCommand;
use App\Ship\Exception\InsufficientCargoException;
use App\Ship\Exception\InsufficientResourcesException;
use App\Ship\Exception\ShipCargoOverflowException;
use App\Ship\Exception\ShipNotDockedException;
use App\Ship\Exception\ShipNotReadyException;
use App\Ship\Model\Ship;
use App\Ship\Repository\ShipRepository;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Tests\Integration\IntegrationTestCase;
use DateTimeImmutable;

final class CargoTransferTest extends IntegrationTestCase
{
    private CommandBusInterface $bus;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
    }

    public function test_build_transport_small_sets_cargo_capacity(): void
    {
        $planet = $this->seedPlanet(ironBar: 200, popTotal: 50);

        $ship = $this->bus->dispatch(new BuildShipCommand($planet->getId(), ShipType::TRANSPORT_SMALL));

        self::assertSame(ShipType::TRANSPORT_SMALL, $ship->getType());
        self::assertSame(200, $ship->getCargoVolumeCapacity());
        self::assertSame(0, $ship->getCargo()->getTotalUnits());
        self::assertSame(0, $ship->getCargoVolumeUsed());
    }

    public function test_load_resources_into_transport(): void
    {
        // TRANSPORT_SMALL cargoVolume = 200 m³, IRON_BAR multi = 1.5 m³/Unit
        // → max 133 IRON_BAR ladbar. Wir laden 50.
        $ship = $this->seedReadyTransport(ironBarOnPlanet: 500);

        $loaded = $this->bus->dispatch(new LoadCargoCommand(
            shipId: $ship->getId(),
            resources: [ResourceType::IRON_BAR->value => 50],
        ));

        self::assertSame(50, $loaded->getCargo()->getResource(ResourceType::IRON_BAR));
        self::assertSame(75, $loaded->getCargoVolumeUsed()); // 50 × 1.5

        $this->em->clear();
        $reloaded = self::getContainer()->get(ShipRepository::class)->find($ship->getId());
        self::assertSame(50, $reloaded->getCargo()->getResource(ResourceType::IRON_BAR));
        self::assertSame(450, $reloaded->getPlanet()->getResource(ResourceType::IRON_BAR)->getAmount());
    }

    public function test_load_pop_assigns_on_planet_and_loads_into_ship(): void
    {
        $ship = $this->seedReadyTransport(ironBarOnPlanet: 100, popTotal: 50);
        $home = $ship->getPlanet();

        $this->bus->dispatch(new LoadCargoCommand(
            shipId: $ship->getId(),
            popCount: 10,
        ));

        $this->em->clear();
        $reloadedHome = $this->em->find(Planet::class, $home->getId());
        $reloadedShip = self::getContainer()->get(ShipRepository::class)->find($ship->getId());

        self::assertSame(10, $reloadedShip->getCargo()->getPopCount());
        // Pop wurde am Heimatplanet assigned (zusätzlich zur Schiff-Crew, die schon assigned war beim Build)
        self::assertSame(10 + $reloadedShip->getPopulationAssigned(), $reloadedHome->getPopulation()->getAssigned());
    }

    public function test_load_rejects_when_cargo_volume_exceeded(): void
    {
        // TRANSPORT_SMALL = 200 m³. IRON_BAR multi = 1.5 → 140 Units = 210 m³ → overflow.
        $ship = $this->seedReadyTransport(ironBarOnPlanet: 5000);

        $this->expectException(ShipCargoOverflowException::class);
        $this->bus->dispatch(new LoadCargoCommand(
            shipId: $ship->getId(),
            resources: [ResourceType::IRON_BAR->value => 140],
        ));
    }

    /** T-329: Wasser belegt 1 m³ je Einheit, 200 und 201 treffen die Grenze genau. */
    public function test_a_built_small_transporter_holds_exactly_200_cubic_metres(): void
    {
        $home = $this->seedPlanet(ironBar: 200, popTotal: 50);
        $home->addResource(Resource::generateWithAmount(ResourceType::WATER, 500));
        $ship = $this->bus->dispatch(new BuildShipCommand($home->getId(), ShipType::TRANSPORT_SMALL));
        $ship->setFinishedAt(new DateTimeImmutable('-1 hour'));
        $this->em->flush();

        try {
            $this->bus->dispatch(new LoadCargoCommand(shipId: $ship->getId(), resources: [ResourceType::WATER->value => 201]));
            self::fail('201 m³ passen nicht');
        } catch (ShipCargoOverflowException) {
        }
        self::assertSame(0, $ship->getCargoVolumeUsed());
        self::assertSame(500, $home->getResourceAmount(ResourceType::WATER));

        $this->bus->dispatch(new LoadCargoCommand(shipId: $ship->getId(), resources: [ResourceType::WATER->value => 200]));

        self::assertSame(200, $ship->getCargo()->getResource(ResourceType::WATER));
        self::assertSame(200, $ship->getCargoVolumeUsed());
        self::assertSame(300, $home->getResourceAmount(ResourceType::WATER));
    }

    public function test_load_rejects_when_planet_resource_insufficient(): void
    {
        $ship = $this->seedReadyTransport(ironBarOnPlanet: 50);

        $this->expectException(InsufficientResourcesException::class);
        $this->bus->dispatch(new LoadCargoCommand(
            shipId: $ship->getId(),
            resources: [ResourceType::IRON_BAR->value => 60],
        ));
    }

    public function test_load_works_on_non_transport_ship_t178(): void
    {
        // T-178: alle Schiffe können laden, kein Transport-Filter mehr.
        // GENERIC ShipType → 50 m³ Cargo-Volume.
        $home = $this->seedPlanet(ironBar: 500, popTotal: 50);
        $ship = $this->bus->dispatch(new BuildShipCommand($home->getId(), ShipType::GENERIC));
        $ship->setFinishedAt(new DateTimeImmutable('-1 hour'));
        $this->em->flush();

        self::assertSame(50, $ship->getCargoVolumeCapacity());

        $loaded = $this->bus->dispatch(new LoadCargoCommand(
            shipId: $ship->getId(),
            resources: [ResourceType::IRON_BAR->value => 10], // 10 × 1.5 = 15 m³ → fits
        ));

        self::assertSame(10, $loaded->getCargo()->getResource(ResourceType::IRON_BAR));
    }

    public function test_load_rejects_when_ship_not_ready(): void
    {
        $ship = $this->seedReadyTransport(ironBarOnPlanet: 200, ready: false);

        $this->expectException(ShipNotReadyException::class);
        $this->bus->dispatch(new LoadCargoCommand(
            shipId: $ship->getId(),
            resources: [ResourceType::IRON_BAR->value => 10],
        ));
    }

    public function test_unload_after_arrival_transfers_resources_to_target_planet(): void
    {
        $ship = $this->seedReadyTransport(ironBarOnPlanet: 500);

        $this->bus->dispatch(new LoadCargoCommand(
            shipId: $ship->getId(),
            resources: [ResourceType::IRON_BAR->value => 50],
        ));

        // T-335: Entladen geht nur auf eigenen Planeten.
        $target = Planet::generatePlanet(PlanetId::generate());
        $ship->getPlanet()->getPlayer()->claimPlanet($target);
        // T-331: Barren brauchen einen Raumhafen.
        $target->addBuilding(new Building(BuildingId::generate(), BuildingType::SPACEPORT, 1));
        $this->em->persist($target);
        $this->em->flush();

        // T-017: Movement geschieht via Fleet. Hier simulieren wir die Ankunft
        // direkt durch ship.setPlanet — wirklicher Fleet-Flow ist in T-017 Tests.
        $ship->setPlanet($target);
        $this->em->flush();

        $this->bus->dispatch(new UnloadCargoCommand(
            shipId: $ship->getId(),
            resources: [ResourceType::IRON_BAR->value => 50],
        ));

        $this->em->clear();
        $reloadedTarget = $this->em->find(Planet::class, $target->getId());
        self::assertSame(50, $reloadedTarget->getResource(ResourceType::IRON_BAR)->getAmount());

        $reloadedShip = self::getContainer()->get(ShipRepository::class)->find($ship->getId());
        self::assertSame(0, $reloadedShip->getCargo()->getTotalUnits());
        self::assertSame($target->getId()->__toString(), $reloadedShip->getPlanet()->getId()->__toString());
    }

    public function test_unload_rejects_when_cargo_insufficient(): void
    {
        $ship = $this->seedReadyTransport(ironBarOnPlanet: 200);

        $this->bus->dispatch(new LoadCargoCommand(
            shipId: $ship->getId(),
            resources: [ResourceType::IRON_BAR->value => 50],
        ));

        $this->expectException(InsufficientCargoException::class);
        $this->bus->dispatch(new UnloadCargoCommand(
            shipId: $ship->getId(),
            resources: [ResourceType::IRON_BAR->value => 100],
        ));
    }

    public function test_load_throws_when_ship_not_docked(): void
    {
        $ship = $this->seedReadyTransport(ironBarOnPlanet: 200);
        $ship->setPlanet(null);
        $this->em->flush();

        $this->expectException(ShipNotDockedException::class);
        $this->bus->dispatch(new LoadCargoCommand(
            shipId: $ship->getId(),
            resources: [ResourceType::IRON_BAR->value => 10],
        ));
    }

    private function seedPlanet(int $ironBar, int $popTotal): Planet
    {
        $player = new Player(PlayerId::generate());
        $planet = Planet::generatePlanet(PlanetId::generate());
        $player->claimPlanet($planet);

        $planet->addResource(Resource::generateWithAmount(ResourceType::IRON_BAR, $ironBar));
        $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::SHIPYARD, 1));

        if ($popTotal > 0) {
            $planet->getPopulation()->grow($popTotal);
        }

        $this->em->persist($player);
        $this->em->flush();

        return $planet;
    }

    private function seedReadyTransport(
        int $ironBarOnPlanet = 200,
        int $popTotal = 50,
        bool $ready = true,
    ): Ship {
        $home = $this->seedPlanet(ironBar: $ironBarOnPlanet, popTotal: $popTotal);

        $ship = new Ship(
            id: ShipId::generate(),
            type: ShipType::TRANSPORT_SMALL,
            populationAssigned: 15,
            cargoVolumeCapacity: 200,
        );
        $ship->setPlanet($home);
        $ship->setFinishedAt(
            $ready
                ? new DateTimeImmutable('-1 hour')
                : new DateTimeImmutable('+1 hour'),
        );

        // 15 Pop assigned (Schiff-Crew bei Build)
        if ($home->getPopulation()->getFree() >= 15) {
            $home->getPopulation()->assign(15);
        }

        $this->em->persist($ship);
        $this->em->flush();

        return $ship;
    }
}
