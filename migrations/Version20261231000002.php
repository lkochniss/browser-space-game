<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** T-361: Wie viele der Besatzung am Heimatplaneten gebunden sind. Bestehende Schiffe haben NULL: alle. */
final class Version20261231000002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'T-361: ships.population_bound';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('ships')->addColumn('population_bound', 'integer', ['notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $schema->getTable('ships')->dropColumn('population_bound');
    }
}
