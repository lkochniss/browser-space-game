<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * T-257: Vom Spieler gesetzte Lagergrenzen je Rohstoff. NULL = überall die Vorgabe.
 */
final class Version20261224000004 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'T-257: planets.storage_limits';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('planets')->addColumn('storage_limits', 'json', ['notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $schema->getTable('planets')->dropColumn('storage_limits');
    }
}
