<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * T-312: Fortgesetzte Handelsroute, die ihre Flotte noch zum Ziel der Etappe schicken muss.
 */
final class Version20261227000002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'T-312: trade_routes.resend_fleet';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('trade_routes')->addColumn('resend_fleet', 'boolean', ['default' => false]);
    }

    public function down(Schema $schema): void
    {
        $schema->getTable('trade_routes')->dropColumn('resend_fleet');
    }
}
