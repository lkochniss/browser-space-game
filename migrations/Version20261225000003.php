<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * T-333: Die Sprungweite gilt je Sprung, der letzte eigene Planet wird nicht mehr gebraucht. Eigene Migration: zusammen mit den
 * neuen Spalten hielte Doctrine das Löschen für ein Umbenennen und schriebe Planeten-IDs in `origin_rim_id`.
 */
final class Version20261225000003 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'T-333: drops fleets.last_own_planet_id';
    }

    public function up(Schema $schema): void
    {
        $fleets = $schema->getTable('fleets');
        $fleets->removeForeignKey('FK_FLEETS_LAST_OWN_PLANET');
        $fleets->dropIndex('IDX_FLEETS_LAST_OWN_PLANET');
        $fleets->dropColumn('last_own_planet_id');
    }

    public function down(Schema $schema): void
    {
        $fleets = $schema->getTable('fleets');
        $fleets->addColumn('last_own_planet_id', 'string', ['notnull' => false, 'length' => 36, 'fixed' => true]);
        $fleets->addIndex(['last_own_planet_id'], 'IDX_FLEETS_LAST_OWN_PLANET');
        $fleets->addForeignKeyConstraint('planets', ['last_own_planet_id'], ['id'], [], 'FK_FLEETS_LAST_OWN_PLANET');
    }
}
