<?php

declare(strict_types=1);

namespace App\Tests\Demo\Service;

use App\Demo\Service\DemoSession;
use App\POI\Model\AsteroidField;
use App\POI\Model\FieldRespawn;
use App\POI\ValueObject\PoiId;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\Service\SalvageProcessor;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Tests\Integration\IntegrationTestCase;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20270102000002;
use Psr\Log\NullLogger;

/** T-406: Spielstände und Datenbanken ohne die Tabelle `field_respawns`. */
final class FieldRespawnUpgradeTest extends IntegrationTestCase
{
    public function test_an_old_save_loads_salvages_at_the_new_rate_and_schedules_emptied_fields(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $home = $session->getOrCreatePlayer()->getPlanets()->first();
        $start = new \DateTimeImmutable('2030-01-01 12:00:00');
        $ids = [];
        foreach (['big' => 100_000, 'small' => 20] as $name => $amount) {
            $field = new AsteroidField(PoiId::generate(), $home->getSolarSystem(), $name, ['iron_ore' => $amount]);
            $this->em->persist($field);
            $ship = new Ship(ShipId::generate(), ShipType::SALVAGE, 0, cargoVolumeCapacity: 100_000);
            $ship->setPlanet($home);
            $ship->setSupplies(96, 96, 96);
            $ship->startSalvage((string) $field->getId(), ResourceType::IRON_ORE, $start);
            $this->em->persist($ship);
            $ids[$name] = [$ship->getId(), $field->getId()];
        }
        $this->em->flush();
        $this->em->clear();
        $this->em->getConnection()->executeStatement('DROP TABLE field_respawns');

        self::assertNotNull($session->findPlayer());

        self::assertTrue($this->tableExists());
        self::getContainer()->get(SalvageProcessor::class)->runTick($start->modify('+2 hours'));
        $this->em->clear();
        self::assertSame(600, $this->em->find(Ship::class, $ids['big'][0])->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertSame(20, $this->em->find(Ship::class, $ids['small'][0])->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertNotNull($this->em->find(FieldRespawn::class, $ids['small'][1]));
    }

    public function test_the_migration_adds_and_removes_the_table(): void
    {
        require_once dirname(__DIR__, 3) . '/migrations/Version20270102000002.php';
        $connection = $this->em->getConnection();
        $connection->executeStatement('DROP TABLE field_respawns');
        $migration = new Version20270102000002($connection, new NullLogger());

        $this->apply($migration->up(...));
        self::assertTrue($this->tableExists());
        // Die Spalten passen zum Mapping: ein Eintrag lässt sich speichern und lesen.
        $player = self::getContainer()->get(DemoSession::class)->reset();
        $id = PoiId::generate();
        $system = $player->getPlanets()->first()->getSolarSystem();
        $this->em->persist(new FieldRespawn($id, $system, new \DateTimeImmutable('2030-01-15 12:00:00')));
        $this->em->flush();
        $this->em->clear();
        self::assertSame('2030-01-15 12:00:00', $this->em->find(FieldRespawn::class, $id)?->getDueAt()->format('Y-m-d H:i:s'));

        $this->apply($migration->down(...));
        self::assertFalse($this->tableExists());
    }

    private function tableExists(): bool
    {
        return $this->em->getConnection()->createSchemaManager()->tablesExist(['field_respawns']);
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
