<?php

declare(strict_types=1);

namespace App\Tests\Demo\Service;

use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Fleet\Command\CreateFleetCommand;
use App\Fleet\Command\MoveFleetCommand;
use App\Fleet\Model\Fleet;
use App\Fleet\Service\FleetArrivalService;
use App\Fleet\ValueObject\FleetId;
use App\Fleet\ValueObject\FleetStatus;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Research\Model\PlayerResearch;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\IntegrationTestCase;
use DateTimeImmutable;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20261227000001;
use Psr\Log\NullLogger;

/**
 * T-332: Spielstände und Datenbanken ohne `fleets.route_stops` und `fleets.route_changed`.
 */
final class RouteColumnsUpgradeTest extends IntegrationTestCase
{
    public function test_an_old_save_gets_the_columns_and_a_running_route_flies_on(): void
    {
        $clock = self::getContainer()->get(AdjustableClock::class);
        $clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $session = self::getContainer()->get(DemoSession::class);
        $player = $session->getOrCreatePlayer();
        $home = $player->getPlanets()->first();
        $home->getSolarSystem()->placeAt(1000, 1000);
        $home->setOrbit(4);
        $planets = [];
        foreach ([1002, 1004] as $x) {
            $system = SolarSystem::generate(SolarSystemId::generate());
            $system->placeAt($x, 1000);
            $planet = Planet::generatePlanet(PlanetId::generate());
            $planet->setOrbit(4);
            $system->addPlanet($planet);
            $player->claimPlanet($planet);
            $this->em->persist($system);
            $this->em->persist($planet);
            $planets[] = $planet;
        }
        [$stop, $target] = $planets;
        foreach (Ship::TANK_RESOURCES as $type) {
            $home->ensureResource($type)->setAmount(1000);
            $stop->ensureResource($type)->setAmount(1000);
        }
        $this->em->persist(PlayerResearch::generate($player, 'ftl_hyperdrive', 1));
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_LARGE, 0);
        $ship->setPlanet($home);
        $this->em->persist($ship);
        $this->em->flush();
        $bus = self::getContainer()->get(CommandBusInterface::class);
        $fleet = $bus->dispatch(new CreateFleetCommand($player->getId(), [$ship->getId()]));
        $bus->dispatch(new MoveFleetCommand($fleet->getId(), $target->getId()));
        [$fleetId, $targetId] = [$fleet->getId(), (string) $target->getId()];
        $this->em->clear();
        $connection = $this->em->getConnection();
        $connection->executeStatement('ALTER TABLE fleets DROP COLUMN route_stops');
        $connection->executeStatement('ALTER TABLE fleets DROP COLUMN route_changed');

        self::assertNotNull($session->findPlayer());

        $this->em->clear();
        $fleet = $this->em->find(Fleet::class, $fleetId);
        self::assertNull($fleet->getRouteStops());
        self::assertFalse($fleet->isRouteChanged());
        self::assertSame($targetId, (string) $fleet->getRouteDestination()?->getId());
        $clock->reset($fleet->getArrivedAt());
        self::getContainer()->get(FleetArrivalService::class)->resolveArrivedFleets();
        self::assertSame($targetId, (string) $fleet->getTargetPlanet()?->getId());
        self::assertFalse($fleet->isRouteChanged());
    }

    public function test_the_migration_adds_nullable_columns_the_fleet_can_use_and_removes_them_again(): void
    {
        require_once dirname(__DIR__, 3) . '/migrations/Version20261227000001.php';
        $player = new Player(PlayerId::generate());
        $fleet = new Fleet(FleetId::generate(), $player, FleetStatus::DOCKED);
        $this->em->persist($player);
        $this->em->persist($fleet);
        $this->em->flush();
        $fleetId = $fleet->getId();
        $this->em->clear();
        $connection = $this->em->getConnection();
        $connection->executeStatement('ALTER TABLE fleets DROP COLUMN route_stops');
        $connection->executeStatement('ALTER TABLE fleets DROP COLUMN route_changed');
        $migration = new Version20261227000001($connection, new NullLogger());

        $this->apply($migration->up(...));

        // Bestehende Flotten: nichts gewählt. Danach lässt sich eine Wahl speichern.
        $fleet = $this->em->find(Fleet::class, $fleetId);
        self::assertNull($fleet->getRouteStops());
        self::assertFalse($fleet->isRouteChanged());
        $stopId = (string) PlanetId::generate();
        $fleet->followRoute(SolarSystem::generate(SolarSystemId::generate()), 1, 2, false, [$stopId]);
        $fleet->endRoute();
        $fleet->setRouteChanged(true);
        $this->em->flush();
        $this->em->clear();
        self::assertTrue($this->em->find(Fleet::class, $fleetId)->isRouteChanged());
        $connection->executeStatement('UPDATE fleets SET route_stops = ?', [json_encode([$stopId])]);
        $this->em->clear();
        self::assertSame([$stopId], $this->em->find(Fleet::class, $fleetId)->getRouteStops());

        $this->apply($migration->down(...));

        self::assertSame([], array_intersect(['route_stops', 'route_changed'], $this->fleetColumns()));
    }

    /** @param \Closure(Schema): void $change */
    private function apply(\Closure $change): void
    {
        $connection = $this->em->getConnection();
        $manager = $connection->createSchemaManager();
        $from = $manager->introspectSchema();
        $to = clone $from;
        $change($to);
        $diff = $manager->createComparator()->compareSchemas($from, $to);
        foreach ($connection->getDatabasePlatform()->getAlterSchemaSQL($diff) as $sql) {
            $connection->executeStatement($sql);
        }
    }

    /** @return list<string> */
    private function fleetColumns(): array
    {
        return array_column($this->em->getConnection()->fetchAllAssociative('PRAGMA table_info(fleets)'), 'name');
    }
}
