<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * T-257: Das Lagerhaus wird zum Depot mit wählbarer Lagerart je Stufe. Bestehende Stufen
 * bleiben ohne Eintrag (NULL) und zählen damit als Schüttgutlager.
 */
final class Version20261224000003 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'T-257: buildings.storage_kinds + warehouse → depot';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('buildings')->addColumn('storage_kinds', 'json', ['notnull' => false]);
    }

    public function postUp(Schema $schema): void
    {
        $this->connection->executeStatement("UPDATE buildings SET type = 'depot' WHERE type = 'warehouse'");
    }

    public function down(Schema $schema): void
    {
        $schema->getTable('buildings')->dropColumn('storage_kinds');
    }

    public function postDown(Schema $schema): void
    {
        $this->connection->executeStatement("UPDATE buildings SET type = 'warehouse' WHERE type = 'depot'");
    }
}
