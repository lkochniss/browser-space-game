<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * T-295: Verbrauch des laufenden Flugs und letzter eigener Planet einer Flotte.
 */
final class Version20261224000009 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'T-295: fleets.consumption_permille, fleets.last_own_planet_id';
    }

    public function up(Schema $schema): void
    {
        $fleets = $schema->getTable('fleets');
        $fleets->addColumn('consumption_permille', 'integer', ['notnull' => false]);
        $fleets->addColumn('last_own_planet_id', 'string', ['notnull' => false, 'length' => 36, 'fixed' => true]);
        $fleets->addIndex(['last_own_planet_id'], 'IDX_FLEETS_LAST_OWN_PLANET');
        $fleets->addForeignKeyConstraint('planets', ['last_own_planet_id'], ['id'], [], 'FK_FLEETS_LAST_OWN_PLANET');
    }

    public function down(Schema $schema): void
    {
        $fleets = $schema->getTable('fleets');
        $fleets->removeForeignKey('FK_FLEETS_LAST_OWN_PLANET');
        $fleets->dropIndex('IDX_FLEETS_LAST_OWN_PLANET');
        $fleets->dropColumn('consumption_permille')->dropColumn('last_own_planet_id');
    }
}
