<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** T-353: Letzter Abflug einer Handelsroute von der Quelle. */
final class Version20261228000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'T-353: trade_routes.last_departure_at';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('trade_routes')->addColumn('last_departure_at', 'datetime_immutable', ['notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $schema->getTable('trade_routes')->dropColumn('last_departure_at');
    }
}
