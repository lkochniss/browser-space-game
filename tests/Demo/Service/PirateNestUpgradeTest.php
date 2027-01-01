<?php

declare(strict_types=1);

namespace App\Tests\Demo\Service;

use App\Demo\Service\DemoSession;
use App\POI\ValueObject\NestStrength;
use App\SolarSystem\Service\OuterClusterService;
use App\Tests\Battle\NestWorld;
use App\Tests\Integration\IntegrationTestCase;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20270101000002;
use Psr\Log\NullLogger;

/** T-074: Spielstände und Datenbanken von vor den Piratennestern. */
final class PirateNestUpgradeTest extends IntegrationTestCase
{
    use NestWorld;

    public function test_an_old_save_gets_the_nests_exactly_once(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $player = $session->getOrCreatePlayer();
        self::getContainer()->get(OuterClusterService::class)->open($player, $player->getPlanets()->first()->getSolarSystem(), 3);
        $this->makeOld();
        self::assertNotContains('nest_strength', $this->columns('pois'));
        self::assertNotContains('defender_nest_id', $this->columns('battles'));

        foreach (['erstes Laden', 'zweites Laden'] as $load) {
            $player = $session->findPlayer();

            self::assertNotNull($player, $load);
            self::assertCount(2, $this->nests(NestStrength::WEAK), $load);
            self::assertCount(3, $this->nests(NestStrength::STRONG), $load);
            self::assertSame(NestStrength::WEAK, $this->nestIn($player->getPlanets()->first()->getSolarSystem())->getStrength());
            self::assertCount(5, array_unique(array_map(static fn ($nest): string => (string) $nest->getSolarSystem()->getId(), [...$this->nests(NestStrength::WEAK), ...$this->nests(NestStrength::STRONG)])));
            $this->em->clear();
        }
    }

    public function test_the_migration_is_reversible(): void
    {
        $this->makeOld();

        // SQLite kennt die Namen der Fremdschlüssel nicht mehr, darum beides am selben Schema.
        $this->apply(function (Schema $schema): void {
            $this->migration()->up($schema);
            $this->migration()->down($schema);
        });
        self::assertNotContains('nest_strength', $this->columns('pois'));
        self::assertNotContains('defender_nest_id', $this->columns('battles'));

        $this->apply($this->migration()->up(...));

        self::assertContains('nest_strength', $this->columns('pois'));
        self::assertContains('nest_returns_at', $this->columns('pois'));
        self::assertContains('defender_nest_id', $this->columns('battles'));
    }

    private function makeOld(): void
    {
        $connection = $this->em->getConnection();
        $connection->executeStatement("DELETE FROM pois WHERE type = 'pirate_nest'");
        $this->em->clear();
        // Im Testschema heißen Fremdschlüssel und Index anders als in der Migration.
        $this->apply(static function (Schema $schema): void {
            $battles = $schema->getTable('battles');
            foreach ($battles->getForeignKeys() as $name => $key) {
                if ($key->getLocalColumns() === ['defender_nest_id']) {
                    $battles->removeForeignKey($name);
                }
            }
            foreach ($battles->getIndexes() as $name => $index) {
                if ($index->getColumns() === ['defender_nest_id']) {
                    $battles->dropIndex($name);
                }
            }
            $battles->dropColumn('defender_nest_id');
            $schema->getTable('pois')->dropColumn('nest_strength');
            $schema->getTable('pois')->dropColumn('nest_returns_at');
        });
    }

    private function migration(): Version20270101000002
    {
        require_once dirname(__DIR__, 3) . '/migrations/Version20270101000002.php';

        return new Version20270101000002($this->em->getConnection(), new NullLogger());
    }

    /** @return list<string> */
    private function columns(string $table): array
    {
        return array_column($this->em->getConnection()->fetchAllAssociative(sprintf('PRAGMA table_info(%s)', $table)), 'name');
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
}
