<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** T-365: Bauschlange je Planet. */
final class Version20270101000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'T-365: build_queue';
    }

    public function up(Schema $schema): void
    {
        $queue = $schema->createTable('build_queue');
        $queue->addColumn('id', 'string', ['length' => 36, 'fixed' => true]);
        $queue->addColumn('planet_id', 'string', ['length' => 36, 'fixed' => true]);
        $queue->addColumn('job', 'string', ['length' => 16]);
        $queue->addColumn('building_type', 'string', ['length' => 32]);
        $queue->addColumn('position', 'integer');
        $queue->addColumn('queued_at', 'datetime_immutable');
        $queue->addColumn('paid', 'json');
        $queue->addColumn('building_id', 'string', ['length' => 36, 'fixed' => true, 'notnull' => false]);
        $queue->addColumn('storage_kind', 'string', ['length' => 16, 'notnull' => false]);
        $queue->addColumn('blocked', 'boolean', ['default' => false]);
        $queue->setPrimaryKey(['id']);
        $queue->addIndex(['planet_id'], 'IDX_BUILD_QUEUE_PLANET');
        $queue->addForeignKeyConstraint('planets', ['planet_id'], ['id'], [], 'FK_BUILD_QUEUE_PLANET');
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('build_queue');
    }
}
