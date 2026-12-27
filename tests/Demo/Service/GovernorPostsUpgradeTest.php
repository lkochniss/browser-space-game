<?php

declare(strict_types=1);

namespace App\Tests\Demo\Service;

use App\Demo\Service\DemoSession;
use App\Governor\Model\GovernorPost;
use App\Tests\Governor\GovernedColonies;
use App\Tests\Integration\IntegrationTestCase;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20261227000007;
use Psr\Log\NullLogger;

/** T-348: Spielstände und Datenbanken ohne `governor_posts`. */
final class GovernorPostsUpgradeTest extends IntegrationTestCase
{
    use GovernedColonies;

    public function test_an_old_save_gets_the_table_and_takes_a_governor(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $session->getOrCreatePlayer();
        $this->em->clear();
        $this->em->getConnection()->executeStatement('DROP TABLE governor_posts');

        $player = $session->findPlayer();

        self::assertNotNull($player);
        self::assertInstanceOf(GovernorPost::class, $this->govern($this->colony($player)));
    }

    public function test_the_migration_creates_a_table_the_entity_can_use_and_drops_it(): void
    {
        require_once dirname(__DIR__, 3) . '/migrations/Version20261227000007.php';
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $connection = $this->em->getConnection();
        $connection->executeStatement('DROP TABLE governor_posts');
        $migration = new Version20261227000007($connection, new NullLogger());

        $this->apply($migration->up(...));
        $id = $this->govern($this->colony($player))->getId();
        $this->em->clear();
        self::assertSame([], $this->em->find(GovernorPost::class, $id)->getReport());

        $this->apply($migration->down(...));
        self::assertFalse($connection->createSchemaManager()->tablesExist(['governor_posts']));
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
