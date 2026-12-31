<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** T-370: Das Tor, hinter dem ein System liegt. Bestehende Systeme haben NULL: Startcluster. */
final class Version20261231000004 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'T-370: solar_systems.gate_system_id';
    }

    public function up(Schema $schema): void
    {
        $systems = $schema->getTable('solar_systems');
        $systems->addColumn('gate_system_id', 'string', ['length' => 36, 'fixed' => true, 'notnull' => false]);
        $systems->addIndex(['gate_system_id'], 'idx_solar_systems_gate');
        $systems->addForeignKeyConstraint('solar_systems', ['gate_system_id'], ['id'], [], 'fk_solar_systems_gate');
    }

    public function down(Schema $schema): void
    {
        $systems = $schema->getTable('solar_systems');
        $systems->removeForeignKey('fk_solar_systems_gate');
        $systems->dropIndex('idx_solar_systems_gate');
        $systems->dropColumn('gate_system_id');
    }
}
