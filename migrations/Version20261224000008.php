<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * T-293, T-294: Platz der Systeme auf der Karte, Kolonieflüge und ihre Vorräte.
 */
final class Version20261224000008 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'T-293/T-294: solar_systems.position_x/y, fleets.colony_flight, ships.colony_supplies';
    }

    public function up(Schema $schema): void
    {
        $systems = $schema->getTable('solar_systems');
        $systems->addColumn('position_x', 'integer', ['notnull' => false]);
        $systems->addColumn('position_y', 'integer', ['notnull' => false]);
        $schema->getTable('fleets')->addColumn('colony_flight', 'string', ['notnull' => false, 'length' => 16]);
        $schema->getTable('ships')->addColumn('colony_supplies', 'json', ['notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $schema->getTable('solar_systems')->dropColumn('position_x')->dropColumn('position_y');
        $schema->getTable('fleets')->dropColumn('colony_flight');
        $schema->getTable('ships')->dropColumn('colony_supplies');
    }
}
