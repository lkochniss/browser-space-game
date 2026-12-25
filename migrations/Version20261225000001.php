<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * T-333: Rand eines Systems als Start, Ziel und Endziel einer Flotte, Umlaufbahn der Planeten. Laufende Flüge behalten Ziel und Ankunft.
 */
final class Version20261225000001 extends AbstractMigration
{
    private const RIMS = ['origin_rim_id' => 'ORIGIN_RIM', 'target_rim_id' => 'TARGET_RIM', 'route_rim_id' => 'ROUTE_RIM'];

    public function getDescription(): string
    {
        return 'T-333: fleets.origin_rim_id, target_rim_id, route_rim_id, planets.orbit';
    }

    public function up(Schema $schema): void
    {
        $fleets = $schema->getTable('fleets');
        foreach (self::RIMS as $column => $name) {
            $fleets->addColumn($column, 'string', ['notnull' => false, 'length' => 36, 'fixed' => true]);
            $fleets->addIndex([$column], 'IDX_FLEETS_' . $name);
            $fleets->addForeignKeyConstraint('solar_systems', [$column], ['id'], [], 'FK_FLEETS_' . $name);
        }

        $schema->getTable('planets')->addColumn('orbit', 'integer', ['notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $schema->getTable('planets')->dropColumn('orbit');

        $fleets = $schema->getTable('fleets');
        foreach (self::RIMS as $column => $name) {
            $fleets->removeForeignKey('FK_FLEETS_' . $name);
            $fleets->dropIndex('IDX_FLEETS_' . $name);
            $fleets->dropColumn($column);
        }
    }
}
