<?php

declare(strict_types=1);

namespace App\Tests\Demo\Service;

use App\Demo\Service\DemoSession;
use App\POI\Model\AsteroidField;
use App\POI\ValueObject\PoiId;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\Service\SalvageProcessor;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Tests\Integration\IntegrationTestCase;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20270102000001;
use Psr\Log\NullLogger;

/** T-405: Spielstände und Datenbanken ohne `ships.salvage_amount_left` und `ships.salvage_until`. */
final class SalvageLimitUpgradeTest extends IntegrationTestCase
{
    public function test_an_old_save_with_a_running_salvage_loads_and_keeps_salvaging(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $home = $session->getOrCreatePlayer()->getPlanets()->first();
        $field = new AsteroidField(PoiId::generate(), $home->getSolarSystem(), 'Kennfeld', ['iron_ore' => 100_000]);
        $this->em->persist($field);
        $ship = new Ship(ShipId::generate(), ShipType::SALVAGE, 0, cargoVolumeCapacity: 100_000);
        $ship->setPlanet($home);
        $ship->setSupplies(96, 96, 96);
        $start = new \DateTimeImmutable('2030-01-01 12:00:00');
        $ship->startSalvage((string) $field->getId(), ResourceType::IRON_ORE, $start);
        $this->em->persist($ship);
        $this->em->flush();
        $id = $ship->getId();
        $this->em->clear();
        $connection = $this->em->getConnection();
        $connection->executeStatement('ALTER TABLE ships DROP COLUMN salvage_amount_left');
        $connection->executeStatement('ALTER TABLE ships DROP COLUMN salvage_until');

        self::assertNotNull($session->findPlayer());

        self::assertContains('salvage_amount_left', $this->columns());
        self::assertContains('salvage_until', $this->columns());
        self::getContainer()->get(SalvageProcessor::class)->runTick($start->modify('+2 hours'));
        $this->em->clear();
        $loaded = $this->em->find(Ship::class, $id);
        self::assertSame(6000, $loaded->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertTrue($loaded->isSalvaging(), 'ohne Grenze wie bisher');
    }

    public function test_the_migration_adds_and_removes_the_columns(): void
    {
        require_once dirname(__DIR__, 3) . '/migrations/Version20270102000001.php';
        $connection = $this->em->getConnection();
        $connection->executeStatement('ALTER TABLE ships DROP COLUMN salvage_amount_left');
        $connection->executeStatement('ALTER TABLE ships DROP COLUMN salvage_until');
        $migration = new Version20270102000001($connection, new NullLogger());

        $this->apply($migration->up(...));
        self::assertContains('salvage_amount_left', $this->columns());
        self::assertContains('salvage_until', $this->columns());

        $this->apply($migration->down(...));
        self::assertNotContains('salvage_amount_left', $this->columns());
        self::assertNotContains('salvage_until', $this->columns());
    }

    /** @return list<string> */
    private function columns(): array
    {
        return array_column($this->em->getConnection()->fetchAllAssociative('PRAGMA table_info(ships)'), 'name');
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
