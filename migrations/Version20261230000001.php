<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** T-363: Erkundete Systeme und der Flug einer Sonde. */
final class Version20261230000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'T-363: player_system_discoveries.explored_at, probes.target_system_id, launched_by_id, arrives_at';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('player_system_discoveries')->addColumn('explored_at', 'datetime_immutable', ['notnull' => false]);

        $probes = $schema->getTable('probes');
        $probes->addColumn('target_system_id', 'string', ['length' => 36, 'fixed' => true, 'notnull' => false]);
        $probes->addColumn('launched_by_id', 'string', ['length' => 36, 'fixed' => true, 'notnull' => false]);
        $probes->addColumn('arrives_at', 'datetime_immutable', ['notnull' => false]);
        $probes->addIndex(['target_system_id'], 'idx_probes_target_system');
        $probes->addIndex(['launched_by_id'], 'idx_probes_launched_by');
        $probes->addForeignKeyConstraint('solar_systems', ['target_system_id'], ['id'], [], 'fk_probes_target_system');
        $probes->addForeignKeyConstraint('players', ['launched_by_id'], ['id'], [], 'fk_probes_launched_by');
    }

    public function down(Schema $schema): void
    {
        $probes = $schema->getTable('probes');
        $probes->removeForeignKey('fk_probes_target_system');
        $probes->removeForeignKey('fk_probes_launched_by');
        $probes->dropIndex('idx_probes_target_system');
        $probes->dropIndex('idx_probes_launched_by');
        foreach (['target_system_id', 'launched_by_id', 'arrives_at'] as $column) {
            $probes->dropColumn($column);
        }
        $schema->getTable('player_system_discoveries')->dropColumn('explored_at');
    }
}
