<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * T-290: Pausengrund der Handelsroute und ob die Hinfracht dieser Runde schon abgeladen und gezählt ist.
 */
final class Version20261227000004 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'T-290: trade_routes.pause_reason, trade_routes.outbound_delivered';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable('trade_routes');
        $table->addColumn('pause_reason', 'string', ['length' => 32, 'notnull' => false]);
        $table->addColumn('outbound_delivered', 'boolean', ['default' => false]);
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable('trade_routes');
        $table->dropColumn('pause_reason');
        $table->dropColumn('outbound_delivered');
    }
}
