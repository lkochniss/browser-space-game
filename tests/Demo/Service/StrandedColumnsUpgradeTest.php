<?php

declare(strict_types=1);

namespace App\Tests\Demo\Service;

use App\Demo\Service\DemoSession;
use App\Fleet\Model\Fleet;
use App\Fleet\ValueObject\FleetId;
use App\Fleet\ValueObject\FleetStatus;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Tests\Integration\IntegrationTestCase;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20261229000001;
use Psr\Log\NullLogger;

/** T-358: Spielstände und Datenbanken ohne `fleets.return_supplies` und `fleets.stranded_since`. */
final class StrandedColumnsUpgradeTest extends IntegrationTestCase
{
    public function test_an_old_save_gets_the_columns_with_empty_values(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $player = $session->getOrCreatePlayer();
        $fleet = new Fleet(FleetId::generate(), $player, FleetStatus::DOCKED);
        $this->em->persist($fleet);
        $this->em->flush();
        $fleetId = $fleet->getId();
        $this->dropColumns();

        self::assertNotNull($session->findPlayer());

        $this->em->clear();
        $fleet = $this->em->find(Fleet::class, $fleetId);
        self::assertSame([0, null], [$fleet->getReturnSupplies(), $fleet->getStrandedSince()]);
    }

    public function test_the_migration_adds_nullable_columns_and_removes_them_again(): void
    {
        require_once dirname(__DIR__, 3) . '/migrations/Version20261229000001.php';
        $player = new Player(PlayerId::generate());
        $fleet = new Fleet(FleetId::generate(), $player, FleetStatus::DOCKED);
        $this->em->persist($player);
        $this->em->persist($fleet);
        $this->em->flush();
        $fleetId = $fleet->getId();
        $this->dropColumns();
        $migration = new Version20261229000001($this->em->getConnection(), new NullLogger());

        $this->apply($migration->up(...));

        $fleet = $this->em->find(Fleet::class, $fleetId);
        self::assertSame([0, null], [$fleet->getReturnSupplies(), $fleet->getStrandedSince()]);
        $fleet->setReturnSupplies(7);
        $fleet->setStrandedSince(new \DateTimeImmutable('2030-01-01 12:00:00'));
        $this->em->flush();
        $this->em->clear();
        self::assertSame(7, $this->em->find(Fleet::class, $fleetId)->getReturnSupplies());

        $this->apply($migration->down(...));

        self::assertSame([], array_intersect(['return_supplies', 'stranded_since'], array_column($this->em->getConnection()->fetchAllAssociative('PRAGMA table_info(fleets)'), 'name')));
    }

    private function dropColumns(): void
    {
        $this->em->clear();
        foreach (['return_supplies', 'stranded_since'] as $column) {
            $this->em->getConnection()->executeStatement('ALTER TABLE fleets DROP COLUMN ' . $column);
        }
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
