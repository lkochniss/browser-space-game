<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** T-406: Leer abgebaute Asteroidenfelder, die neu entstehen. */
final class Version20270102000002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'T-406: field_respawns';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->createTable('field_respawns');
        $table->addColumn('id', 'string', ['length' => 36, 'fixed' => true]);
        $table->addColumn('solar_system_id', 'string', ['length' => 36, 'fixed' => true]);
        $table->addColumn('due_at', 'datetime_immutable');
        $table->setPrimaryKey(['id']);
        $table->addForeignKeyConstraint('solar_systems', ['solar_system_id'], ['id']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('field_respawns');
    }
}
