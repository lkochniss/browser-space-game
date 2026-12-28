<?php

declare(strict_types=1);

namespace App\Tests\Demo\Service;

use App\Demo\Service\DemoSession;
use App\Tests\Integration\IntegrationTestCase;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20261228000001;
use Psr\Log\NullLogger;

/** T-353: Spielstände und Datenbanken ohne `trade_routes.last_departure_at`. */
final class RouteDepartureUpgradeTest extends IntegrationTestCase
{
    public function test_an_old_save_gets_the_empty_column(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $session->getOrCreatePlayer();
        $this->em->clear();
        $this->em->getConnection()->executeStatement('ALTER TABLE trade_routes DROP COLUMN last_departure_at');

        self::assertNotNull($session->findPlayer());

        self::assertContains('last_departure_at', $this->columns());
    }

    public function test_the_migration_adds_and_removes_the_column(): void
    {
        require_once dirname(__DIR__, 3) . '/migrations/Version20261228000001.php';
        $connection = $this->em->getConnection();
        $connection->executeStatement('ALTER TABLE trade_routes DROP COLUMN last_departure_at');
        $migration = new Version20261228000001($connection, new NullLogger());

        $this->apply($migration->up(...));
        self::assertContains('last_departure_at', $this->columns());

        $this->apply($migration->down(...));
        self::assertNotContains('last_departure_at', $this->columns());
    }

    /** @return list<string> */
    private function columns(): array
    {
        return array_column($this->em->getConnection()->fetchAllAssociative('PRAGMA table_info(trade_routes)'), 'name');
    }

    /** @param callable(Schema): void $change */
    private function apply(callable $change): void
    {
        $connection = $this->em->getConnection();
        $schemaManager = $connection->createSchemaManager();
        $before = $schemaManager->introspectSchema();
        $after = clone $before;
        $change($after);
        $diff = $schemaManager->createComparator()->compareSchemas($before, $after);
        foreach ($connection->getDatabasePlatform()->getAlterSchemaSQL($diff) as $sql) {
            $connection->executeStatement($sql);
        }
    }
}
