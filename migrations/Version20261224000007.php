<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * T-209: Beginn, letzter Tick und Seed der Welt. Die Zeile entsteht beim ersten Vorspulen, damit
 * gibt es für die Zeit davor keine Ticks.
 */
final class Version20261224000007 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'T-209: world_ticks (nummerierte Welt-Ticks)';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->createTable('world_ticks');
        $table->addColumn('id', 'integer', ['notnull' => true]);
        $table->addColumn('started_at', 'bigint', ['notnull' => true]);
        $table->addColumn('last_tick', 'integer', ['notnull' => true, 'default' => 0]);
        $table->addColumn('seed', 'string', ['notnull' => true, 'length' => 32]);
        $table->setPrimaryKey(['id']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('world_ticks');
    }
}
