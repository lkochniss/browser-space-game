<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** T-279: Das Sternentor je Spieler. */
final class Version20261231000003 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'T-279: stargates';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->createTable('stargates');
        $table->addColumn('id', 'string', ['length' => 36, 'fixed' => true]);
        $table->addColumn('player_id', 'string', ['length' => 36, 'fixed' => true]);
        $table->addColumn('completed_stages', 'integer');
        $table->addColumn('stage_started', 'boolean');
        $table->addColumn('paused', 'boolean');
        $table->addColumn('delivered', 'json');
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['player_id']);
        $table->addForeignKeyConstraint('players', ['player_id'], ['id']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('stargates');
    }
}
