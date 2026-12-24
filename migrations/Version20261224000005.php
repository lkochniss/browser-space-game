<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * T-260: Gezählte Wartezeit bis zu neuen Siedlern auf der Heimat. NULL = keine.
 */
final class Version20261224000005 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'T-260: planets.resettlement_wait_ticks';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('planets')->addColumn('resettlement_wait_ticks', 'integer', ['notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $schema->getTable('planets')->dropColumn('resettlement_wait_ticks');
    }
}
