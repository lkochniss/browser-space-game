<?php

declare(strict_types=1);

namespace App\Tests\Discovery\Service;

use App\Discovery\Model\PlayerSystemDiscovery;
use App\Discovery\Service\ExploredSystemsUpgrade;
use App\Fleet\Model\Fleet;
use App\Fleet\Service\FleetArrivalService;
use App\Fleet\ValueObject\FleetId;
use App\Fleet\ValueObject\FleetStatus;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\POI\Model\SpaceStation;
use App\POI\ValueObject\PoiId;
use App\Probe\Model\Probe;
use App\Probe\ValueObject\ProbeId;
use App\Probe\ValueObject\ProbeType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\IntegrationTestCase;
use DateTimeImmutable;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20261230000001;
use DoctrineMigrations\Version20261230000002;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;

/**
 * T-363: Umstellung alter Spielstände. Jede Quelle liegt in einem eigenen System, fehlt eine in der Abfrage, fehlt genau ihr System.
 * Dazu Gegenproben: nur entdeckt, unbekannt und nur von einem Fremden benutzt.
 */
final class ExploredSystemsUpgradeTest extends IntegrationTestCase
{
    private Player $player;

    protected function setUp(): void
    {
        parent::setUp();
        $this->player = $this->player();
    }

    /** @return iterable<string, array{string}> */
    public static function sources(): iterable
    {
        foreach (['own planet', 'ship on a planet', 'fleet ship on a planet', 'ship at a station', 'docked at a rim', 'flight to a rim', 'route to a rim', 'flight to a planet', 'route to a planet'] as $source) {
            yield $source => [$source];
        }
    }

    #[DataProvider('sources')]
    public function test_a_system_in_use_counts_as_explored_and_the_others_stay_only_discovered(string $source): void
    {
        $home = $this->planet($this->player);
        $used = $this->system();
        $this->useSystem($source, $used, $home);
        $onlyDiscovered = $this->system();
        $unknown = $this->system();
        $foreignOnly = $this->system();
        $stranger = $this->player();
        $foreignPlanet = $this->planet($stranger, $foreignOnly);
        $foreignShip = $this->ship($foreignPlanet, $foreignPlanet);
        $foreignFleet = new Fleet(FleetId::generate(), $stranger, FleetStatus::DOCKED);
        $foreignFleet->setOrigin($foreignOnly);
        $foreignFleet->attachShip($foreignShip);
        $this->em->persist($foreignFleet);
        $this->em->persist(PlayerSystemDiscovery::generate($this->player, $onlyDiscovered, new DateTimeImmutable('2029-01-01')));
        $this->em->flush();

        $this->upgrade();

        $homeId = (string) $home->getSolarSystem()->getId();
        self::assertEqualsCanonicalizing([$homeId, (string) $used->getId()], $this->systemsOf($this->player, explored: true));
        self::assertSame([(string) $onlyDiscovered->getId()], $this->systemsOf($this->player, explored: false));
        self::assertNotContains((string) $unknown->getId(), $this->systemsOf($this->player, explored: true));
        self::assertSame([(string) $foreignOnly->getId()], $this->systemsOf($stranger, explored: true));
    }

    public function test_an_already_discovered_system_in_use_keeps_one_entry_with_its_discovery_time(): void
    {
        $home = $this->planet($this->player);
        $this->em->persist(PlayerSystemDiscovery::generate($this->player, $home->getSolarSystem(), new DateTimeImmutable('2029-01-01 00:00:00')));
        $this->em->flush();

        $this->upgrade();

        self::assertSame(
            [['discovered_at' => '2029-01-01 00:00:00', 'explored_at' => '2030-01-01 12:00:00']],
            $this->em->getConnection()->fetchAllAssociative('SELECT discovered_at, explored_at FROM player_system_discoveries'),
        );
    }

    public function test_a_running_flight_of_an_old_save_arrives(): void
    {
        $home = $this->planet($this->player);
        $target = $this->planet(null);
        $ship = $this->ship(null, $home);
        $fleet = new Fleet(FleetId::generate(), $this->player, FleetStatus::IN_TRANSIT, $home, $target, new DateTimeImmutable('2030-01-01 11:00:00'), new DateTimeImmutable('2030-01-01 13:00:00'));
        $fleet->attachShip($ship);
        $this->em->persist($fleet);
        $this->em->flush();

        $this->upgrade();
        self::getContainer()->get(FleetArrivalService::class)->resolveArrivedFleets(new DateTimeImmutable('2030-01-01 13:00:00'));

        self::assertTrue($this->fresh($fleet)->isDocked());
        self::assertSame((string) $target->getId(), (string) $this->fresh($ship)->getPlanet()?->getId());
        self::assertContains((string) $target->getSolarSystem()->getId(), $this->systemsOf($this->player, explored: true));
    }

    public function test_both_migrations_upgrade_an_old_sqlite_database_and_the_first_one_reverts(): void
    {
        require_once dirname(__DIR__, 3) . '/migrations/Version20261230000001.php';
        require_once dirname(__DIR__, 3) . '/migrations/Version20261230000002.php';
        $home = $this->planet($this->player);
        $probe = new Probe(ProbeId::generate(), ProbeType::SYSTEM);
        $probe->setPlanet($home);
        $this->em->persist($probe);
        $this->em->flush();
        $probeId = $probe->getId();
        $homeSystem = (string) $home->getSolarSystem()->getId();
        $this->em->clear();
        $connection = $this->em->getConnection();
        $connection->executeStatement('ALTER TABLE player_system_discoveries DROP COLUMN explored_at');
        $connection->executeStatement('CREATE TABLE probes_old (id CHAR(36) NOT NULL, type VARCHAR(32) NOT NULL, planet_id CHAR(36) DEFAULT NULL, finished_at DATETIME DEFAULT NULL, PRIMARY KEY(id))');
        $connection->executeStatement('INSERT INTO probes_old SELECT id, type, planet_id, finished_at FROM probes');
        $connection->executeStatement('DROP TABLE probes');
        $connection->executeStatement('ALTER TABLE probes_old RENAME TO probes');
        $columns = fn (string $table): array => array_column($connection->fetchAllAssociative(sprintf('PRAGMA table_info(%s)', $table)), 'name');

        $first = new Version20261230000001($connection, new NullLogger());
        $this->apply($first->up(...));
        $second = new Version20261230000002($connection, new NullLogger());
        $second->up(new Schema());
        foreach ($second->getSql() as $query) {
            $connection->executeStatement($query->getStatement(), $query->getParameters());
        }

        self::assertSame([], array_diff(['target_system_id', 'launched_by_id', 'arrives_at'], $columns('probes')));
        self::assertSame([$homeSystem], $this->systemsOf($this->player, explored: true));
        self::assertFalse($this->em->find(Probe::class, $probeId)->isLaunched());

        $this->em->clear();
        $this->apply($first->down(...));

        self::assertSame([], array_intersect(['target_system_id', 'launched_by_id', 'arrives_at'], $columns('probes')));
        self::assertNotContains('explored_at', $columns('player_system_discoveries'));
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

    private function upgrade(): void
    {
        $connection = $this->em->getConnection();
        foreach (ExploredSystemsUpgrade::statements($connection, new DateTimeImmutable('2030-01-01 12:00:00')) as [$sql, $values]) {
            $connection->executeStatement($sql, $values);
        }
        $this->em->clear();
    }

    /** @return list<string> */
    private function systemsOf(Player $player, bool $explored): array
    {
        return $this->em->getConnection()->fetchFirstColumn(
            sprintf('SELECT solar_system_id FROM player_system_discoveries WHERE player_id = ? AND explored_at IS %s NULL', $explored ? 'NOT' : ''),
            [(string) $player->getId()],
        );
    }

    private function useSystem(string $source, SolarSystem $used, Planet $home): void
    {
        $fleet = new Fleet(FleetId::generate(), $this->player, FleetStatus::IN_TRANSIT);
        switch ($source) {
            case 'own planet':
                $this->planet($this->player, $used);

                return;
            case 'ship on a planet':
                // Ohne Flotte zählt der Heimatplanet der Besatzung als Besitzer.
                $this->ship($this->planet(null, $used), $home);

                return;
            case 'fleet ship on a planet':
                $fleet->setStatus(FleetStatus::DOCKED);
                $fleet->attachShip($this->ship($this->planet(null, $used), null));
                break;
            case 'ship at a station':
                $station = new SpaceStation(PoiId::generate(), $used, $this->player);
                $this->em->persist($station);
                $this->ship(null, $home)->setStation($station);

                return;
            case 'docked at a rim':
                $fleet->setStatus(FleetStatus::DOCKED);
                $fleet->setOrigin($used);
                break;
            case 'flight to a rim':
                $fleet->setTarget($used);
                break;
            case 'route to a rim':
                $fleet->followRoute($used, 1, 2, false);
                break;
            case 'flight to a planet':
                $fleet->setTarget($this->planet(null, $used));
                break;
            case 'route to a planet':
                $fleet->followRoute($this->planet(null, $used), 1, 2, false);
                break;
        }
        $this->em->persist($fleet);
    }

    private function player(): Player
    {
        $player = new Player(PlayerId::generate());
        $this->em->persist($player);

        return $player;
    }

    private function system(): SolarSystem
    {
        $system = SolarSystem::generate(SolarSystemId::generate());
        $this->em->persist($system);

        return $system;
    }

    private function planet(?Player $owner, ?SolarSystem $system = null): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        ($system ?? $this->system())->addPlanet($planet);
        $owner?->claimPlanet($planet);
        $this->em->persist($planet);

        return $planet;
    }

    private function ship(?Planet $at, ?Planet $home): Ship
    {
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_LARGE, 0);
        // Der erste Planet wird zum Heimatplaneten der Besatzung.
        $ship->setPlanet($home);
        $ship->setPlanet($at);
        $this->em->persist($ship);

        return $ship;
    }
}
