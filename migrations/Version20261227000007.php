<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** T-348: Gouverneure im Amt. */
final class Version20261227000007 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'T-348: governor_posts';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->createTable('governor_posts');
        $table->addColumn('id', 'string', ['length' => 36]);
        $table->addColumn('crew_id', 'string', ['length' => 36]);
        $table->addColumn('planet_id', 'string', ['length' => 36]);
        $table->addColumn('since', 'datetime_immutable');
        $table->addColumn('project_id', 'string', ['length' => 36, 'notnull' => false]);
        $table->addColumn('report', 'json');
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['crew_id']);
        $table->addUniqueIndex(['planet_id']);
        $table->addForeignKeyConstraint('crew', ['crew_id'], ['id']);
        $table->addForeignKeyConstraint('planets', ['planet_id'], ['id']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('governor_posts');
    }
}
