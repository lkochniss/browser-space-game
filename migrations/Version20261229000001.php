<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** T-358: Rückflugvorrat einer Handelsroute und seit wann eine Flotte festsitzt. */
final class Version20261229000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'T-358: fleets.return_supplies, fleets.stranded_since';
    }

    public function up(Schema $schema): void
    {
        $fleets = $schema->getTable('fleets');
        $fleets->addColumn('return_supplies', 'integer', ['notnull' => false]);
        $fleets->addColumn('stranded_since', 'datetime_immutable', ['notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $schema->getTable('fleets')->dropColumn('return_supplies');
        $schema->getTable('fleets')->dropColumn('stranded_since');
    }
}
