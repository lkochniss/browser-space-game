<?php

declare(strict_types=1);

namespace App\Tests\Stargate;

use App\Demo\Service\DemoSession;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\ClusterKind;
use App\Tests\Integration\IntegrationTestCase;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20261231000004;
use Psr\Log\NullLogger;

/** T-370: Spielstände und Datenbanken ohne `solar_systems.gate_system_id`. */
final class OuterClusterUpgradeTest extends IntegrationTestCase
{
    use StargateWorld;

    protected function setUp(): void
    {
        parent::setUp();
        require_once dirname(__DIR__, 2) . '/migrations/Version20261231000004.php';
        $this->player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $this->home = $this->player->getPlanets()->first();
    }

    public function test_an_old_save_with_stage_three_gets_the_column_and_opens_the_cluster(): void
    {
        $this->secondPlanet();
        $this->completeUpTo(3);
        $systems = count($this->em->getRepository(SolarSystem::class)->findAll());
        $this->apply($this->dropGateColumn(...));
        self::assertNotContains('gate_system_id', $this->columns());
        $this->em->clear();

        $player = self::getContainer()->get(DemoSession::class)->findPlayer();

        self::assertNotNull($player);
        self::assertContains('gate_system_id', $this->columns());
        $this->player = $player;
        $this->home = $player->getPlanets()->first();
        self::assertCount($systems, $this->em->getRepository(SolarSystem::class)->findAll());
        $this->completeUpTo(4);
        $this->em->clear();
        self::assertCount(3, $this->outer());
    }

    public function test_the_migration_keeps_existing_systems_in_the_start_cluster_and_is_reversible(): void
    {
        $this->apply($this->dropGateColumn(...));
        self::assertNotContains('gate_system_id', $this->columns());
        $count = (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM solar_systems');

        $this->apply($this->migration()->up(...));
        $this->em->clear();

        $systems = $this->em->getRepository(SolarSystem::class)->findAll();
        self::assertCount($count, $systems);
        foreach ($systems as $system) {
            self::assertSame(ClusterKind::START, $system->getCluster());
        }
        // Die migrierte Spalte trägt einen Außencluster.
        $this->player = self::getContainer()->get(DemoSession::class)->findPlayer();
        $this->home = $this->player->getPlanets()->first();
        $this->secondPlanet();
        $this->completeUpTo(4);
        $this->em->clear();
        self::assertCount(3, $this->outer());

        $this->apply($this->migration()->down(...));
        self::assertNotContains('gate_system_id', $this->columns());
        self::assertSame($count + 3, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM solar_systems'));
    }

    /** Der Stand vor T-370. Im Testschema heißen Fremdschlüssel und Index anders als in der Migration. */
    private function dropGateColumn(Schema $schema): void
    {
        $systems = $schema->getTable('solar_systems');
        foreach ($systems->getForeignKeys() as $name => $key) {
            if ($key->getLocalColumns() === ['gate_system_id']) {
                $systems->removeForeignKey($name);
            }
        }
        foreach ($systems->getIndexes() as $name => $index) {
            if ($index->getColumns() === ['gate_system_id']) {
                $systems->dropIndex($name);
            }
        }
        $systems->dropColumn('gate_system_id');
    }

    /** @return list<SolarSystem> */
    private function outer(): array
    {
        return array_values(array_filter(
            $this->em->getRepository(SolarSystem::class)->findAll(),
            static fn (SolarSystem $system): bool => $system->getCluster() === ClusterKind::OUTER,
        ));
    }

    /** @return list<string> */
    private function columns(): array
    {
        return array_column($this->em->getConnection()->fetchAllAssociative('PRAGMA table_info(solar_systems)'), 'name');
    }

    private function migration(): Version20261231000004
    {
        return new Version20261231000004($this->em->getConnection(), new NullLogger());
    }

    /** SQLite baut die Tabelle dafür neu auf. @param callable(Schema): void $change */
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
