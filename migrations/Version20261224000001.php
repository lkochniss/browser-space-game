<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * T-199: Offset der Weltuhr. Die Zeile entsteht beim ersten Vorspulen.
 */
final class Version20261224000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'T-199: world_clock (gespeicherter Uhr-Offset)';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->createTable('world_clock');
        $table->addColumn('id', 'integer', ['notnull' => true]);
        $table->addColumn('offset_seconds', 'bigint', ['notnull' => true, 'default' => 0]);
        $table->setPrimaryKey(['id']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('world_clock');
    }
}
