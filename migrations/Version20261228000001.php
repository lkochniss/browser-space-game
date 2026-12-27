<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** T-349: Lieferaufgaben der Gouverneure und Handelsrouten mit Tagesmenge. */
final class Version20261228000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'T-349: governor_posts.task, trade_routes.daily';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('governor_posts')->addColumn('task', 'json', ['notnull' => false]);
        $schema->getTable('trade_routes')->addColumn('daily', 'json', ['notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $schema->getTable('governor_posts')->dropColumn('task');
        $schema->getTable('trade_routes')->dropColumn('daily');
    }
}
