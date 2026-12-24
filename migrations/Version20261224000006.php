<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * T-261: Laufender Abriss und bezahlte Stufen. NULL = kein Abriss bzw. nichts bezahlt.
 */
final class Version20261224000006 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'T-261: buildings.demolish_at, buildings.paid_levels';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable('buildings');
        $table->addColumn('demolish_at', 'datetime_immutable', ['notnull' => false]);
        $table->addColumn('paid_levels', 'integer', ['notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable('buildings');
        $table->dropColumn('demolish_at');
        $table->dropColumn('paid_levels');
    }
}
