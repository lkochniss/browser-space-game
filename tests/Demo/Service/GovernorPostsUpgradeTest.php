<?php

declare(strict_types=1);

namespace App\Tests\Demo\Service;

use App\Common\Interface\CommandBusInterface;
use App\Demo\Service\DemoSession;
use App\Governor\Command\SetGovernorTaskCommand;
use App\Governor\Model\GovernorPost;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Governor\GovernedColonies;
use App\Tests\Integration\IntegrationTestCase;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20261227000007;
use DoctrineMigrations\Version20261229000002;
use Psr\Log\NullLogger;

/** T-348, T-349: Spielstände und Datenbanken ohne `governor_posts` oder ohne die Spalten der Lieferaufgaben. */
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

    /** T-349: Ein Amt aus einem Spielstand von vorher bleibt und nimmt eine Aufgabe an. */
    public function test_a_save_without_tasks_keeps_its_governor_who_takes_one(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $player = $session->getOrCreatePlayer();
        $colony = $this->colony($player);
        $id = $this->govern($colony)->getId();
        $home = $player->getPlanets()->first()->getId();
        $this->em->clear();
        $this->em->getConnection()->executeStatement('ALTER TABLE governor_posts DROP COLUMN task');
        $this->em->getConnection()->executeStatement('ALTER TABLE trade_routes DROP COLUMN daily');

        $player = $session->findPlayer();

        self::assertNotNull($player);
        $post = $this->em->find(GovernorPost::class, $id);
        self::assertNull($post->getTask());
        self::getContainer()->get(CommandBusInterface::class)->dispatch(
            new SetGovernorTaskCommand($player->getId(), $post->getGovernor()->getId(), $home, ResourceType::IRON_ORE, 40),
        );
        $this->em->clear();
        self::assertSame(40, $this->em->find(GovernorPost::class, $id)->getTask()?->perDay);
    }

    public function test_the_migration_creates_a_table_the_entity_can_use_and_drops_it(): void
    {
        foreach (['20261227000007', '20261229000002'] as $version) {
            require_once dirname(__DIR__, 3) . "/migrations/Version$version.php";
        }
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $connection = $this->em->getConnection();
        $connection->executeStatement('DROP TABLE governor_posts');
        $migration = new Version20261227000007($connection, new NullLogger());

        $this->apply($migration->up(...));
        $connection->executeStatement('ALTER TABLE trade_routes DROP COLUMN daily');
        $tasks = new Version20261229000002($connection, new NullLogger());
        $this->apply($tasks->up(...));
        $id = $this->govern($this->colony($player))->getId();
        $this->em->clear();
        self::assertSame([], $this->em->find(GovernorPost::class, $id)->getReport());

        $this->apply($tasks->down(...));
        self::assertArrayNotHasKey('task', $connection->createSchemaManager()->listTableColumns('governor_posts'));
        self::assertArrayNotHasKey('daily', $connection->createSchemaManager()->listTableColumns('trade_routes'));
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
