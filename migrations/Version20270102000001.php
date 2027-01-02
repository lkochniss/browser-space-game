<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** T-405: Grenze einer Bergung. NULL (auch in alten Spielständen): keine Grenze. */
final class Version20270102000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'T-405: ships.salvage_amount_left, ships.salvage_until';
    }

    public function up(Schema $schema): void
    {
        $ships = $schema->getTable('ships');
        $ships->addColumn('salvage_amount_left', 'integer', ['notnull' => false]);
        $ships->addColumn('salvage_until', 'datetime_immutable', ['notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $ships = $schema->getTable('ships');
        $ships->dropColumn('salvage_until');
        $ships->dropColumn('salvage_amount_left');
    }
}
