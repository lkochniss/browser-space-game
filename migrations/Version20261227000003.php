<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * T-240: Art der Handelsroute (Einzelfahrt), damit Fortsetzen sie nicht zur Dauerroute macht.
 */
final class Version20261227000003 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'T-240: trade_routes.single_trip';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('trade_routes')->addColumn('single_trip', 'boolean', ['default' => false]);
    }

    public function postUp(Schema $schema): void
    {
        // Pausierte Einzelfahrten sind nicht mehr zu erkennen, laufende schon.
        $this->connection->executeStatement("UPDATE trade_routes SET single_trip = 1 WHERE status = 'single_trip'");
    }

    public function down(Schema $schema): void
    {
        $schema->getTable('trade_routes')->dropColumn('single_trip');
    }
}
