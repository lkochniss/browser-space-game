<?php

declare(strict_types=1);

namespace App\Tests\Fleet\Service;

use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Fleet\Command\AbortFlightCommand;
use App\Fleet\Command\CreateFleetCommand;
use App\Fleet\Command\DisbandFleetCommand;
use App\Fleet\Command\MoveFleetCommand;
use App\Fleet\Exception\FleetAtRimException;
use App\Fleet\Exception\JumpRangeExceededException;
use App\Fleet\Exception\NoFlightToAbortException;
use App\Fleet\Model\Fleet;
use App\Fleet\Service\FleetArrivalService;
use App\Fleet\Service\FlightPlanner;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Research\Model\PlayerResearch;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Exception\InsufficientShipSuppliesException;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\IntegrationTestCase;
use App\Trade\Command\CancelRouteCommand;
use App\Trade\Command\CreateFixedRouteCommand;
use App\Trade\ValueObject\RouteGood;
use DateTimeImmutable;

/**
 * T-333: Halt am Rand eines Systems und der Weg von dort weg. Alle Planeten liegen auf der mittleren Umlaufbahn (10 Vorrat zum Rand).
 */
final class RimFlightTest extends IntegrationTestCase
{
    private CommandBusInterface $bus;
    private AdjustableClock $clock;
    private Player $player;
    private Planet $home;
    /** @var array<int, SolarSystem> */
    private array $systems = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->player = new Player(PlayerId::generate());
        $this->em->persist($this->player);
        $this->home = $this->planet(0, $this->player);
        $this->tankStock($this->home, 1000);
        $this->em->persist(PlayerResearch::generate($this->player, 'ftl_hyperdrive', 1));
        $this->em->flush();
    }

    public function test_a_fleet_holds_at_a_rim_without_consumption_and_jumps_on_beyond_the_old_range(): void
    {
        [, , $far] = [$this->planet(2), $this->planet(4), $this->planet(4, $this->player)];
        $ship = $this->ship(ShipType::TRANSPORT_LARGE);
        // Hin und zurück sind 194, 2 mehr als der Tank.
        $this->load($ship, 10);
        $fleet = $this->fleet($ship);

        $this->move($fleet, $this->systems[2], fullTank: true);
        $this->arrive($fleet);

        self::assertTrue($fleet->isDocked());
        self::assertSame($this->systems[2], $fleet->getOrigin());
        self::assertNull($ship->getPlanet());
        // 17 zum Rand und 80 für 2 Schritte bei Tempo 0,6.
        self::assertSame(192 - 97, $ship->getTankTicks());
        $this->clock->advanceSeconds(10 * 86_400);
        self::getContainer()->get(FleetArrivalService::class)->resolveArrivedFleets();
        self::assertSame(192 - 97, $ship->getTankTicks());

        // Ziel ist 4 Schritte von der Heimat, der Hyperraum-Antrieb springt 2. Nötig sind 97: 80 im Tank und 10 Fracht reichen nicht.
        $ship->setSupplies(80, 80, 80);
        try {
            $this->move($fleet, $far);
            self::fail('Tank zu leer');
        } catch (InsufficientShipSuppliesException $e) {
            self::assertSame(['water' => 7, 'food' => 7, 'oxygen' => 7], $e->missing);
        }
        $this->load($ship, 7);
        $this->move($fleet, $far);
        $this->arrive($fleet);
        self::assertSame($far, $ship->getPlanet());
        self::assertSame(0, $ship->getTankTicks());
    }

    public function test_from_a_rim_even_an_empty_fleet_gets_home_and_it_cannot_be_disbanded_there(): void
    {
        $this->planet(1);
        $ship = $this->ship(ShipType::GENERIC);
        $fleet = $this->fleet($ship);
        $this->move($fleet, $this->systems[1]);
        $this->arrive($fleet);
        try {
            $this->bus->dispatch(new DisbandFleetCommand($fleet->getId()));
            self::fail('aufgelöst');
        } catch (FleetAtRimException) {
        }
        self::assertSame($fleet, $ship->getFleet());
        $ship->setSupplies(0, 0, 0);
        $this->em->flush();

        $this->abort($fleet);
        self::assertSame($this->home, $fleet->getTargetPlanet());
        $this->arrive($fleet);

        self::assertSame($this->home, $ship->getPlanet());
        $this->bus->dispatch(new DisbandFleetCommand($fleet->getId()));
        self::assertNull($ship->getFleet());
    }

    public function test_a_flight_from_a_rim_turns_back_to_it_and_one_to_a_rim_turns_back_home(): void
    {
        $colony = $this->planet(1, $this->player);
        $ship = $this->ship(ShipType::TRANSPORT_LARGE);
        $fleet = $this->fleet($ship);
        $this->move($fleet, $this->systems[1]);
        $this->clock->advanceSeconds(480);
        $this->abort($fleet);
        self::assertSame($this->home, $fleet->getTargetPlanet());
        try {
            $this->abort($fleet);
            self::fail('schon auf dem Rückweg');
        } catch (NoFlightToAbortException) {
        }
        $this->arrive($fleet);
        self::assertSame($this->home, $ship->getPlanet());

        $this->move($fleet, $this->systems[1]);
        $this->arrive($fleet);
        $this->move($fleet, $colony);
        $this->clock->advanceSeconds(480);
        $this->abort($fleet);
        $this->arrive($fleet);
        self::assertTrue($fleet->isAtRim());
        self::assertSame($this->systems[1], $fleet->getOrigin());
    }

    public function test_a_start_to_a_rim_needs_the_way_home_and_a_reachable_system(): void
    {
        $this->planet(1);
        $this->planet(4);
        // Hin 34 und zurück 34.
        $this->tankStock($this->home, 67);
        $fleet = $this->fleet($this->ship(ShipType::GENERIC));
        try {
            $this->move($fleet, $this->systems[1]);
            self::fail('Rückweg nicht gedeckt');
        } catch (InsufficientShipSuppliesException $e) {
            self::assertSame([68, 34], [$e->supplies, $e->reserve]);
        }
        self::assertTrue($fleet->isDocked());
        $this->tankStock($this->home, 68);
        $this->move($fleet, $this->systems[1]);

        $this->expectException(JumpRangeExceededException::class);
        $this->move($this->fleet($this->ship(ShipType::GENERIC)), $this->systems[4]);
    }

    public function test_the_home_rim_is_reached_and_left_without_a_star_drive(): void
    {
        $this->em->getConnection()->executeStatement('DELETE FROM player_research');
        $this->em->flush();
        $near = $this->planet(0);
        $ship = $this->ship(ShipType::GENERIC);
        $fleet = $this->fleet($ship);

        $this->move($fleet, $this->systems[0]);
        self::assertSame(1200, $fleet->getArrivedAt()->getTimestamp() - $fleet->getDepartedAt()->getTimestamp());
        $this->arrive($fleet);
        self::assertSame(10, $ship->getTankTicks());

        // Der Planet nebenan bräuchte 10 dorthin und 2 nach Hause: das geht nur über die Heimat.
        $this->move($fleet, $near);
        self::assertSame([$this->home, $near], [$fleet->getTarget(), $fleet->getDestination()]);
        $this->clock->reset($fleet->getArrivedAt());
        self::getContainer()->get(FleetArrivalService::class)->resolveArrivedFleets();
        $this->arrive($fleet);
        self::assertSame($near, $ship->getPlanet());
    }

    public function test_cancelling_a_trade_route_at_a_rim_does_not_strand_the_ship(): void
    {
        $target = $this->planet(1, $this->player);
        $ship = $this->ship(ShipType::TRANSPORT_LARGE);
        $route = $this->bus->dispatch(new CreateFixedRouteCommand(
            $this->player->getId(), $ship->getId(), $this->home->getId(), $target->getId(), [new RouteGood(ResourceType::WATER, 10, 0)],
        ));
        $fleet = $ship->getFleet();
        $this->move($fleet, $this->systems[1]);
        $this->arrive($fleet);

        $this->bus->dispatch(new CancelRouteCommand($route->getId()));

        self::assertSame($fleet, $ship->getFleet());
        $this->abort($fleet);
        $this->arrive($fleet);
        self::assertNotNull($ship->getPlanet());
    }

    /** Laufender Flug und Tank eines Spielstands von vor T-333 bleiben, die Planeten bekommen einmal Umlaufbahnen. */
    public function test_a_save_from_before_keeps_arrival_and_target_and_gets_home(): void
    {
        $free = $this->planet(1);
        $ship = $this->ship(ShipType::GENERIC);
        $fleet = $this->fleet($ship);
        $this->move($fleet, $free);
        // Wie früher berechnet: 6 h und je 24 Ticks hin und zurück.
        $arrival = $this->clock->now()->modify('+21600 seconds');
        $fleet->setArrivedAt($arrival);
        $fleet->setConsumptionPermille(1000);
        $ship->setSupplies(48, 48, 48);
        $this->em->flush();
        [$fleetId, $shipId, $freeId, $homeId] = [$fleet->getId(), $ship->getId(), $free->getId(), $this->home->getId()];
        $this->em->clear();
        $connection = $this->em->getConnection();
        $connection->executeStatement('PRAGMA foreign_keys = OFF');
        $this->dropFromTable('fleets', ['origin_rim_id', 'target_rim_id', 'route_rim_id'], 'last_own_planet_id CHAR(36) DEFAULT NULL');
        $this->dropFromTable('planets', ['orbit']);

        $session = self::getContainer()->get(DemoSession::class);
        self::assertNotNull($session->findPlayer());
        $this->em->clear();
        $orbits = fn (): array => $connection->fetchAllKeyValue('SELECT id, orbit FROM planets ORDER BY id');
        $first = $orbits();
        self::assertNotContains(null, $first);
        self::assertNotNull($session->findPlayer());
        self::assertSame($first, $orbits());

        $this->em->clear();
        [$fleet, $ship] = [$this->em->find(Fleet::class, $fleetId), $this->em->find(Ship::class, $shipId)];
        self::assertEquals($arrival, $fleet->getArrivedAt());
        self::assertTrue($fleet->getTargetPlanet()->getId()->equals($freeId));
        $this->arrive($fleet);
        self::assertTrue($ship->getPlanet()->getId()->equals($freeId));
        $home = $this->em->find(Planet::class, $homeId);
        self::assertSame(
            self::getContainer()->get(FlightPlanner::class)->flight($ship->getPlanet(), $home, $fleet->getPlayer(), 1.0)->supplies(),
            $ship->getTankTicks(),
        );
        $this->move($fleet, $home);
        $this->arrive($fleet);
        self::assertSame($home, $ship->getPlanet());
    }

    /**
     * Drei Flotten eines alten Spielstands: über einen Zwischenstopp unterwegs, im Heimatsystem unterwegs und auf einem freien Planeten
     * mit dem Tank für den früheren, kürzeren Heimweg.
     */
    public function test_a_save_from_before_keeps_routes_and_refills_ships_waiting_on_free_planets(): void
    {
        $near = $this->planet(0);
        [$free, $stop, $far] = [$this->planet(1), $this->planet(2, $this->player), $this->planet(4, $this->player)];
        $this->tankStock($stop, 1000);
        [$onRoute, $inSystem, $resting] = array_map(fn (ShipType $type): Fleet => $this->fleet($this->ship($type)), [ShipType::TRANSPORT_LARGE, ShipType::GENERIC, ShipType::GENERIC]);
        $this->move($onRoute, $far);
        self::assertSame([$stop, $far], [$onRoute->getTarget(), $onRoute->getDestination()]);
        $this->move($inSystem, $near);
        $this->move($resting, $free);
        $this->clock->reset($resting->getArrivedAt());
        $onRoute->setArrivedAt($this->clock->now()->modify('+5 hours'));
        $inSystem->setArrivedAt($this->clock->now()->modify('+20 minutes'));
        $this->em->flush();
        self::getContainer()->get(FleetArrivalService::class)->resolveArrivedFleets();
        self::assertSame($free, $resting->getOrigin());
        // Früher waren es nur die 24 Ticks des Sprungs, der Weg zu den Rändern fehlte.
        $resting->getShips()->first()->setSupplies(24, 24, 24);
        $this->em->flush();
        $arrivals = [$onRoute->getArrivedAt(), $inSystem->getArrivedAt()];
        $ids = array_map(static fn (Fleet $fleet) => $fleet->getId(), [$onRoute, $inSystem, $resting]);
        $planetIds = array_map(static fn (Planet $planet): PlanetId => $planet->getId(), [$this->home, $near, $stop, $far]);
        $this->em->clear();
        $this->em->getConnection()->executeStatement('PRAGMA foreign_keys = OFF');
        $this->dropFromTable('fleets', ['origin_rim_id', 'target_rim_id', 'route_rim_id'], 'last_own_planet_id CHAR(36) DEFAULT NULL');
        $this->dropFromTable('planets', ['orbit']);

        self::assertNotNull(self::getContainer()->get(DemoSession::class)->findPlayer());

        $this->em->clear();
        [$onRoute, $inSystem, $resting] = array_map(fn ($id): Fleet => $this->em->find(Fleet::class, $id), $ids);
        [$home, $near, $stop, $far] = array_map(fn (PlanetId $id): Planet => $this->em->find(Planet::class, $id), $planetIds);
        self::assertEquals($arrivals, [$onRoute->getArrivedAt(), $inSystem->getArrivedAt()]);
        self::assertSame([$stop, $far, $near], [$onRoute->getTarget(), $onRoute->getDestination(), $inSystem->getTarget()]);

        $this->move($resting, $home);
        $this->arrive($inSystem);
        self::assertSame($near, $inSystem->getOrigin());
        $this->clock->reset($onRoute->getArrivedAt());
        self::getContainer()->get(FleetArrivalService::class)->resolveArrivedFleets();
        self::assertSame($far, $onRoute->getTarget());
        foreach ([$onRoute, $resting] as $fleet) {
            $this->arrive($fleet);
        }
        self::assertSame([$far, $home], [$onRoute->getOrigin(), $resting->getOrigin()]);
    }

    /** @param list<string> $columns */
    private function dropFromTable(string $table, array $columns, ?string $add = null): void
    {
        $connection = $this->em->getConnection();
        $schema = (new \Doctrine\ORM\Tools\SchemaTool($this->em))
            ->getSchemaFromMetadata($this->em->getMetadataFactory()->getAllMetadata())
            ->getTable($table);
        foreach ($schema->getForeignKeys() as $name => $key) {
            if (array_intersect($key->getLocalColumns(), $columns) !== []) {
                $schema->removeForeignKey($name);
            }
        }
        foreach ($schema->getIndexes() as $name => $index) {
            if (array_intersect($index->getColumns(), $columns) !== []) {
                $schema->dropIndex($name);
            }
        }
        array_map($schema->dropColumn(...), $columns);
        $kept = implode(', ', array_map(static fn ($column): string => $column->getName(), $schema->getColumns()));
        $connection->executeStatement(sprintf('CREATE TEMPORARY TABLE before_333 AS SELECT %s FROM %s', $kept, $table));
        $connection->executeStatement('DROP TABLE ' . $table);
        foreach ($connection->getDatabasePlatform()->getCreateTableSQL($schema) as $sql) {
            $connection->executeStatement($sql);
        }
        $connection->executeStatement(sprintf('INSERT INTO %1$s (%2$s) SELECT %2$s FROM before_333', $table, $kept));
        $connection->executeStatement('DROP TABLE before_333');
        if ($add !== null) {
            $connection->executeStatement(sprintf('ALTER TABLE %s ADD COLUMN %s', $table, $add));
        }
    }

    private function move(Fleet $fleet, Planet|SolarSystem $target, bool $fullTank = false): void
    {
        $this->bus->dispatch(new MoveFleetCommand($fleet->getId(), $target->getId(), $fullTank));
    }

    private function abort(Fleet $fleet): void
    {
        $this->bus->dispatch(new AbortFlightCommand($this->player->getId(), $fleet->getId()));
    }

    private function arrive(Fleet $fleet): void
    {
        $this->clock->reset($fleet->getArrivedAt());
        self::getContainer()->get(FleetArrivalService::class)->resolveArrivedFleets();
        self::assertTrue($fleet->isDocked());
    }

    private function fleet(Ship $ship): Fleet
    {
        return $this->bus->dispatch(new CreateFleetCommand($this->player->getId(), [$ship->getId()]));
    }

    private function ship(ShipType $type): Ship
    {
        $ship = new Ship(ShipId::generate(), $type, 0, cargoVolumeCapacity: 500);
        $ship->setPlanet($this->home);
        $this->em->persist($ship);
        $this->em->flush();

        return $ship;
    }

    private function planet(int $x, ?Player $owner = null): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        $planet->setOrbit(4);
        if (!isset($this->systems[$x])) {
            $this->systems[$x] = SolarSystem::generate(SolarSystemId::generate());
            $this->systems[$x]->placeAt($x, 0);
            $this->em->persist($this->systems[$x]);
        }
        $this->systems[$x]->addPlanet($planet);
        $owner?->claimPlanet($planet);
        $this->em->persist($planet);
        $this->em->flush();
        if ($owner !== $this->player) {
            $this->explore($this->player, $planet->getSolarSystem());
        }

        return $planet;
    }

    private function load(Ship $ship, int $amount): void
    {
        foreach (Ship::TANK_RESOURCES as $type) {
            $ship->loadResourceCargo($type, $amount);
        }
        $this->em->flush();
    }

    private function tankStock(Planet $planet, int $amount): void
    {
        foreach (Ship::TANK_RESOURCES as $type) {
            $planet->ensureResource($type)->setAmount($amount);
        }
        $this->em->flush();
    }
}
