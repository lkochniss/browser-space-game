<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** T-074: Piratennester und Kämpfe gegen sie. */
final class Version20270101000002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'T-074: pois.nest_strength, pois.nest_returns_at, battles.defender_nest_id';
    }

    public function up(Schema $schema): void
    {
        $pois = $schema->getTable('pois');
        $pois->addColumn('nest_strength', 'string', ['length' => 16, 'notnull' => false]);
        $pois->addColumn('nest_returns_at', 'datetime_immutable', ['notnull' => false]);
        $battles = $schema->getTable('battles');
        $battles->addColumn('defender_nest_id', 'string', ['length' => 36, 'fixed' => true, 'notnull' => false]);
        $battles->addIndex(['defender_nest_id'], 'IDX_BATTLES_DEFENDER_NEST');
        $battles->addForeignKeyConstraint('pois', ['defender_nest_id'], ['id'], [], 'FK_BATTLES_DEFENDER_NEST');
    }

    public function down(Schema $schema): void
    {
        $battles = $schema->getTable('battles');
        $battles->removeForeignKey('FK_BATTLES_DEFENDER_NEST');
        $battles->dropIndex('IDX_BATTLES_DEFENDER_NEST');
        $battles->dropColumn('defender_nest_id');
        $pois = $schema->getTable('pois');
        $pois->dropColumn('nest_returns_at');
        $pois->dropColumn('nest_strength');
    }
}
