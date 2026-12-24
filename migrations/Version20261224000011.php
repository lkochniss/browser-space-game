<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * T-307: Route einer Flotte mit Zwischenstopps.
 */
final class Version20261224000011 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'T-307: fleets.route_destination_id, route_leg, route_legs, route_full_tank';
    }

    public function up(Schema $schema): void
    {
        $fleets = $schema->getTable('fleets');
        $fleets->addColumn('route_destination_id', 'string', ['notnull' => false, 'length' => 36, 'fixed' => true]);
        $fleets->addColumn('route_leg', 'integer', ['notnull' => false]);
        $fleets->addColumn('route_legs', 'integer', ['notnull' => false]);
        $fleets->addColumn('route_full_tank', 'boolean', ['notnull' => false]);
        $fleets->addIndex(['route_destination_id'], 'IDX_FLEETS_ROUTE_DESTINATION');
        $fleets->addForeignKeyConstraint('planets', ['route_destination_id'], ['id'], [], 'FK_FLEETS_ROUTE_DESTINATION');
    }

    public function down(Schema $schema): void
    {
        $fleets = $schema->getTable('fleets');
        $fleets->removeForeignKey('FK_FLEETS_ROUTE_DESTINATION');
        $fleets->dropIndex('IDX_FLEETS_ROUTE_DESTINATION');
        $fleets->dropColumn('route_destination_id')->dropColumn('route_leg')->dropColumn('route_legs')->dropColumn('route_full_tank');
    }
}
