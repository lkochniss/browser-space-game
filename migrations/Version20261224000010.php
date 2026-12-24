<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * T-303: Forschungs-Warteschlange.
 */
final class Version20261224000010 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'T-303: research_queue';
    }

    public function up(Schema $schema): void
    {
        $queue = $schema->createTable('research_queue');
        $queue->addColumn('id', 'string', ['length' => 36, 'fixed' => true]);
        $queue->addColumn('player_id', 'string', ['length' => 36, 'fixed' => true]);
        $queue->addColumn('node_slug', 'string', ['length' => 64]);
        $queue->addColumn('position', 'integer');
        $queue->addColumn('queued_at', 'datetime_immutable');
        $queue->addColumn('primary_planet_id', 'string', ['length' => 36, 'notnull' => false]);
        $queue->addColumn('booster_planet_ids', 'json');
        $queue->setPrimaryKey(['id']);
        $queue->addIndex(['player_id'], 'IDX_RESEARCH_QUEUE_PLAYER');
        $queue->addForeignKeyConstraint('players', ['player_id'], ['id'], [], 'FK_RESEARCH_QUEUE_PLAYER');
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('research_queue');
    }
}
