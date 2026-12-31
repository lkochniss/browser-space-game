<?php

declare(strict_types=1);

namespace App\Tests\Stargate;

use App\Demo\Service\DemoSession;
use App\Tests\Integration\IntegrationTestCase;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20261231000003;
use Psr\Log\NullLogger;

/** T-279: Spielstände und Datenbanken ohne die Tabelle `stargates`. */
final class StargateUpgradeTest extends IntegrationTestCase
{
    use StargateWorld;

    public function test_an_old_save_gets_the_table_and_starts_a_stage(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $session->getOrCreatePlayer();
        $this->em->clear();
        $this->em->getConnection()->executeStatement('DROP TABLE stargates');

        $player = $session->findPlayer();

        self::assertNotNull($player);
        $this->player = $player;
        $this->secondPlanet();
        self::assertSame(1, $this->start(1)->getRunningStage());
    }

    public function test_the_migration_creates_a_table_the_entity_can_use_and_drops_it(): void
    {
        require_once dirname(__DIR__, 2) . '/migrations/Version20261231000003.php';
        $this->player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $this->secondPlanet();
        $connection = $this->em->getConnection();
        $connection->executeStatement('DROP TABLE stargates');
        $migration = new Version20261231000003($connection, new NullLogger());

        $this->apply($migration->up(...));
        $this->start(1);
        $this->em->clear();
        self::assertSame(1, $this->gate()?->getRunningStage());

        $this->apply($migration->down(...));
        self::assertFalse($connection->createSchemaManager()->tablesExist(['stargates']));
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
