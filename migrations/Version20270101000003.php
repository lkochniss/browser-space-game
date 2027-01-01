<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** T-397: Pendelbergung. */
final class Version20270101000003 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'T-397: ships.shuttle_field_id, ships.shuttle_planet_id';
    }

    public function up(Schema $schema): void
    {
        $ships = $schema->getTable('ships');
        $ships->addColumn('shuttle_field_id', 'string', ['length' => 36, 'notnull' => false]);
        $ships->addColumn('shuttle_planet_id', 'string', ['length' => 36, 'notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $ships = $schema->getTable('ships');
        $ships->dropColumn('shuttle_planet_id');
        $ships->dropColumn('shuttle_field_id');
    }
}
