<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * T-332: Gewählte Zwischenstopps einer Flotte. NULL bei laufenden Flügen: sie suchen wie bisher an jedem Stopp neu.
 */
final class Version20261227000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'T-332: fleets.route_stops, route_changed';
    }

    public function up(Schema $schema): void
    {
        $fleets = $schema->getTable('fleets');
        $fleets->addColumn('route_stops', 'json', ['notnull' => false]);
        $fleets->addColumn('route_changed', 'boolean', ['notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $fleets = $schema->getTable('fleets');
        $fleets->dropColumn('route_stops');
        $fleets->dropColumn('route_changed');
    }
}
