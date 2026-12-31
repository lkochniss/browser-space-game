<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * T-361: Ruinen und Zustand der Gebäude. Schon ausgestorbene Kolonien macht der nächste Welt-Tick zu Ruinen (`ColonyRuinService`), ihr
 * Verfall zählt ab dann.
 */
final class Version20261231000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'T-361: planets.ruined_at, planets.ruin_days, buildings.condition_percent';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('planets')->addColumn('ruined_at', 'datetime_immutable', ['notnull' => false]);
        $schema->getTable('planets')->addColumn('ruin_days', 'integer', ['notnull' => false]);
        $schema->getTable('buildings')->addColumn('condition_percent', 'integer', ['notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $schema->getTable('planets')->dropColumn('ruined_at');
        $schema->getTable('planets')->dropColumn('ruin_days');
        $schema->getTable('buildings')->dropColumn('condition_percent');
    }
}
