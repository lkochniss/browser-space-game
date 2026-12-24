<?php

declare(strict_types=1);

namespace App\Tests\Demo\Service;

use App\Building\ValueObject\BuildingType;
use App\Common\Interface\ClockInterface;
use App\Common\Interface\CommandBusInterface;
use App\Demo\Exception\OutdatedSaveException;
use App\Demo\Service\DemoSession;
use App\Faction\Service\FactionSeedService;
use App\Player\Repository\PlayerRepository;
use App\POI\Repository\PoiRepository;
use App\Resource\ValueObject\ResourceType;
use App\SolarSystem\Repository\SolarSystemRepository;
use App\Tests\Integration\IntegrationTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

final class DemoSessionTest extends IntegrationTestCase
{
    public function test_get_or_create_creates_the_player_with_start_setup_when_missing(): void
    {
        $players = self::getContainer()->get(PlayerRepository::class);
        self::assertCount(0, $players->findAll());

        $id = (string) self::getContainer()->get(DemoSession::class)->getOrCreatePlayer()->getId();

        // Aus der DB neu laden: der Startzustand muss gespeichert sein.
        $this->em->clear();
        $all = $players->findAll();
        self::assertCount(1, $all);
        self::assertSame($id, (string) $all[0]->getId());
        self::assertCount(1, $all[0]->getPlanets());
        $planet = $all[0]->getPlanets()->first();

        $buildings = [];
        foreach ($planet->getBuildings() as $building) {
            $buildings[] = $building->getType()->value . ':' . $building->getLevel();
        }
        sort($buildings);
        self::assertSame(
            [BuildingType::HQ->value . ':1', BuildingType::HUB->value . ':1', BuildingType::IRON_MINE->value . ':1'],
            $buildings,
        );

        foreach ([
            [ResourceType::IRON_ORE, 3000],
            [ResourceType::WATER, 1500],
            [ResourceType::FOOD, 1500],
            [ResourceType::OXYGEN, 1500],
        ] as [$type, $amount]) {
            self::assertSame($amount, $planet->getResource($type)->getAmount(), $type->value);
        }
    }

    public function test_get_or_create_returns_the_existing_player_without_resetting(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $first = $session->getOrCreatePlayer();
        $id = (string) $first->getId();
        // Abweichung vom Startwert: ein Reset würde wieder 3000 liefern.
        $first->getPlanets()->first()->getResource(ResourceType::IRON_ORE)->setAmount(7);
        $this->em->flush();
        $this->em->clear();

        $second = $session->getOrCreatePlayer();

        self::assertSame($id, (string) $second->getId());
        self::assertSame(7, $second->getPlanets()->first()->getResource(ResourceType::IRON_ORE)->getAmount());
        self::assertCount(1, self::getContainer()->get(PlayerRepository::class)->findAll());
    }

    public function test_a_temporary_read_error_is_reported_and_keeps_the_save(): void
    {
        $container = self::getContainer();
        $stored = $container->get(DemoSession::class)->getOrCreatePlayer();
        $id = (string) $stored->getId();
        $stored->getPlanets()->first()->getResource(ResourceType::IRON_ORE)->setAmount(7);
        $this->em->flush();
        $this->em->clear();

        // Nur der erste Zugriff scheitert, danach liest das Repository wieder.
        $real = $container->get(PlayerRepository::class);
        $failed = false;
        $players = $this->createMock(PlayerRepository::class);
        $players->method('findAll')->willReturnCallback(static function () use ($real, &$failed): array {
            if (!$failed) {
                $failed = true;
                throw new RuntimeException('database is locked');
            }

            return $real->findAll();
        });
        $session = new DemoSession(
            $this->em,
            $players,
            $container->get(SolarSystemRepository::class),
            $container->get(PoiRepository::class),
            $container->get(FactionSeedService::class),
            $container->get(CommandBusInterface::class),
            $container->get(ClockInterface::class),
            'test',
        );

        try {
            $session->getOrCreatePlayer();
            self::fail('Der Lesefehler muss durchgereicht werden.');
        } catch (RuntimeException $e) {
            self::assertSame('database is locked', $e->getMessage());
        }

        $this->em->clear();
        $all = $real->findAll();
        self::assertCount(1, $all);
        self::assertSame($id, (string) $all[0]->getId());
        self::assertSame(7, $all[0]->getPlanets()->first()->getResource(ResourceType::IRON_ORE)->getAmount());
    }

    public function test_a_database_without_tables_is_built(): void
    {
        $this->dropAllTables();
        $session = self::getContainer()->get(DemoSession::class);

        // Nur lesen baut nichts auf.
        self::assertNull($session->findPlayer());
        self::assertFalse($session->schemaExists());

        $id = (string) $session->getOrCreatePlayer()->getId();

        $this->em->clear();
        $all = self::getContainer()->get(PlayerRepository::class)->findAll();
        self::assertCount(1, $all);
        self::assertSame($id, (string) $all[0]->getId());
        self::assertSame(3000, $all[0]->getPlanets()->first()->getResource(ResourceType::IRON_ORE)->getAmount());
    }

    #[DataProvider('outdatedSchemas')]
    public function test_an_outdated_save_is_reported_and_left_unchanged(string $sql, string $missing, string $read): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $this->createSaveWithChangedStock($session);
        $this->em->getConnection()->executeStatement($sql);
        $before = $this->dumpDatabase();

        try {
            $session->{$read}();
            self::fail('Der veraltete Spielstand muss gemeldet werden.');
        } catch (OutdatedSaveException $e) {
            self::assertStringContainsString('(fehlt: ' . $missing . ')', $e->getMessage());
            self::assertStringContainsString('--reset', $e->getMessage());
        }

        // Weder Zeilen noch Tabellen oder Spalten sind angefasst.
        self::assertSame($before, $this->dumpDatabase());
    }

    #[DataProvider('schemaChanges')]
    public function test_reset_rebuilds_an_outdated_save(string $sql): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $oldId = $this->createSaveWithChangedStock($session);
        $this->em->getConnection()->executeStatement($sql);

        $newId = (string) $session->reset()->getId();

        self::assertNotSame($oldId, $newId);
        $this->em->clear();
        // Wirft, falls nach dem Reset noch etwas am Schema fehlt.
        $player = $session->findPlayer();
        self::assertNotNull($player);
        self::assertSame($newId, (string) $player->getId());
        self::assertSame(3000, $player->getPlanets()->first()->getResource(ResourceType::IRON_ORE)->getAmount());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function schemaChanges(): iterable
    {
        yield 'missing column' => ['ALTER TABLE players DROP COLUMN background', 'players.background'];
        yield 'missing table' => ['DROP TABLE player_research', 'player_research'];
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function outdatedSchemas(): iterable
    {
        foreach (self::schemaChanges() as $name => [$sql, $missing]) {
            foreach (['findPlayer', 'getOrCreatePlayer'] as $read) {
                yield $name . ', ' . $read => [$sql, $missing, $read];
            }
        }
    }

    public function test_a_missing_world_clock_is_added_instead_of_reported(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $id = $this->createSaveWithChangedStock($session);
        $this->em->getConnection()->executeStatement('DROP TABLE world_clock');

        $player = $session->getOrCreatePlayer();

        self::assertSame($id, (string) $player->getId());
        self::assertSame(7, $player->getPlanets()->first()->getResource(ResourceType::IRON_ORE)->getAmount());
        self::assertTrue($this->em->getConnection()->createSchemaManager()->tablesExist(['world_clock']));
    }

    public function test_tables_without_a_player_are_filled_and_keep_their_rows(): void
    {
        // Ein Neuaufbau würde die Uhr-Zeile verwerfen und den Namen neu säen.
        $connection = $this->em->getConnection();
        $connection->executeStatement('INSERT INTO world_clock (id, offset_seconds) VALUES (1, 4242)');
        $connection->executeStatement("UPDATE factions SET name = 'Eigener Name' WHERE slug = 'merchant_guild'");

        self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();

        self::assertCount(1, self::getContainer()->get(PlayerRepository::class)->findAll());
        self::assertSame(4242, (int) $connection->fetchOne('SELECT offset_seconds FROM world_clock'));
        self::assertSame(
            'Eigener Name',
            $connection->fetchOne("SELECT name FROM factions WHERE slug = 'merchant_guild'"),
        );
    }

    #[DataProvider('forbiddenEnvironments')]
    public function test_reset_outside_demo_and_test_throws_before_touching_the_database(string $env): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::never())->method(self::anything());
        $players = $this->createMock(PlayerRepository::class);
        $players->expects(self::never())->method(self::anything());
        $bus = $this->createMock(CommandBusInterface::class);
        $bus->expects(self::never())->method(self::anything());

        $session = new DemoSession(
            $em,
            $players,
            $this->createMock(SolarSystemRepository::class),
            $this->createMock(PoiRepository::class),
            self::getContainer()->get(FactionSeedService::class),
            $bus,
            $this->createMock(ClockInterface::class),
            $env,
        );

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($env);
        $session->reset();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function forbiddenEnvironments(): iterable
    {
        yield 'dev' => ['dev'];
        yield 'prod' => ['prod'];
    }

    /**
     * Spielstand mit 7 Eisenerz; ein Neuaufbau hätte wieder 3000 und eine neue ID.
     */
    private function createSaveWithChangedStock(DemoSession $session): string
    {
        $player = $session->getOrCreatePlayer();
        $player->getPlanets()->first()->getResource(ResourceType::IRON_ORE)->setAmount(7);
        $this->em->flush();
        $id = (string) $player->getId();
        $this->em->clear();

        return $id;
    }

    private function dropAllTables(): void
    {
        (new SchemaTool($this->em))->dropSchema($this->em->getMetadataFactory()->getAllMetadata());
        $this->em->clear();
    }

    /**
     * @return array<string, array{columns: list<string>, rows: list<array<string, mixed>>}>
     */
    private function dumpDatabase(): array
    {
        $connection = $this->em->getConnection();
        $schemaManager = $connection->createSchemaManager();
        $tables = $schemaManager->listTableNames();
        sort($tables);

        $dump = [];
        foreach ($tables as $table) {
            $dump[$table] = [
                'columns' => array_keys($schemaManager->listTableColumns($table)),
                'rows' => $connection->fetchAllAssociative(sprintf('SELECT * FROM %s ORDER BY rowid', $table)),
            ];
        }

        return $dump;
    }
}
