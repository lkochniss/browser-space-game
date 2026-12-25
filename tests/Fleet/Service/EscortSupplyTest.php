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
use DateTimeImmutable;

/**
 * T-328: Transporter versorgen die Flotte aus ihrer Fracht.
 *
 * Ein Standardschiff (Tank 96) neben einem großen Transporter (Tank 192, Tempo 0,6): 2 Schritte sind 80 Ticks, hin und zurück 160.
 * Dem Standardschiff fehlen dafür 64 je Rohstoff.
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
        $free = $this->planet(2, false);
        [$transport, $fleet] = $this->mixedFleet(70);

        $route = $this->preview($fleet, $free);
        self::assertSame([], $route->cargoUse);
        self::assertSame(['water' => 64, 'food' => 64, 'oxygen' => 64], $route->cargoHome);

        $this->move($fleet, $free);
        $this->arrive($fleet);
        self::assertSame([70, 70, 70], $this->cargo($transport));

        self::assertSame(['water' => 64, 'food' => 64, 'oxygen' => 64], $this->preview($fleet, $this->home)->cargoUse);
        $this->move($fleet, $this->home);
        $this->arrive($fleet);
        self::assertSame([6, 6, 6], $this->cargo($transport));
        self::assertSame($this->home, $transport->getPlanet());
    }

    public function test_one_unit_short_is_refused_without_a_change(): void
    {
        $free = $this->planet(2, false);
        [$transport, $fleet] = $this->mixedFleet(64);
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
        $stop = $this->planet(2, true);
        $this->setTankStock($stop, 0);
        $free = $this->planet(4, false);
        [$transport, $fleet] = $this->mixedFleet(70);
        $this->setTankStock($this->home, 160); // nur die erste Etappe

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
        $stop = $this->planet(2, true);
        [$transport, $fleet] = $this->mixedFleet(200);
        $this->setTankStock($this->home, 0);
        $target = $this->planet(4, true);
        $this->setTankStock($stop, 1000);

        $this->move($fleet, $target);
        $this->clock->advanceSeconds(9000); // 10 Ticks
        $this->bus->dispatch(new AbortFlightCommand($this->player->getId(), $fleet->getId()));
        self::assertSame([180, 180, 180], $this->cargo($transport));
        $this->arrive($fleet);
        self::assertSame([160, 160, 160], $this->cargo($transport));
        self::assertSame($this->home, $transport->getPlanet());
    }

    public function test_an_escort_carries_the_colony_ship_over_a_dry_stop_and_stays_at_the_colony(): void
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
        self::assertTrue($fleet->isInTransit());
        $this->arrive($fleet);

        self::assertTrue($free->isOwnedBy($this->player));
        self::assertSame($free, $escort->getPlanet());
        self::assertNull($escort->getFleet());
        // Das Kolonieschiff startet mit 96 im Tank und braucht 160, der Tank des Transporters reicht: 64 aus der Fracht.
        self::assertSame([136, 136, 136], $this->cargo($escort));
        $this->em->clear();
        self::assertSame([], $this->em->getRepository(Fleet::class)->findAll());
    }

    public function test_an_aborted_colony_flight_returns_the_escort_too(): void
    {
        $free = $this->planet(2, false);
        $colony = $this->ship(ShipType::COLONY_SHIP);
        $escort = $this->ship(ShipType::TRANSPORT_SMALL, 50);
        $fleet = $this->bus->dispatch(new ColonizePlanetCommand($colony->getId(), $free->getId(), [$escort->getId()]));
        $this->clock->advanceSeconds(900);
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
        $target = $this->planet(2, true);
        [$transport, $fleet] = $this->mixedFleet(60);
        $this->setTankStock($this->home, 99); // 160 nötig
        try {
            $this->move($fleet, $target);
            self::fail();
        } catch (InsufficientShipSuppliesException $e) {
            self::assertSame(['water' => 1, 'food' => 1, 'oxygen' => 1], $e->missing);
        }
        $this->setTankStock($this->home, 100);
        self::assertSame(['water' => 60, 'food' => 60, 'oxygen' => 60], $this->preview($fleet, $target)->cargoUse);
        $this->move($fleet, $target);
        $this->arrive($fleet);
        self::assertSame([0, 0, 0], $this->cargo($transport));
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

    private function resolve(): void
    {
        self::getContainer()->get(FleetArrivalService::class)->resolveArrivedFleets();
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
