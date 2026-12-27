<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * T-341: Bis zu drei Waren je Richtung mit Zielmenge und Mindestbestand. Aus der festen Menge bestehender Routen wird die Zielmenge.
 */
final class Version20261227000005 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'T-341: trade_routes.outbound_goods, trade_routes.return_goods';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE trade_routes ADD outbound_goods JSON DEFAULT NULL, ADD return_goods JSON DEFAULT NULL');
        $this->addSql(<<<'SQL'
            UPDATE trade_routes SET
                outbound_goods = JSON_ARRAY(JSON_OBJECT('resource', outbound_resource, 'target', outbound_qty, 'reserve', 0)),
                return_goods = CASE WHEN return_resource IS NULL OR return_qty IS NULL THEN JSON_ARRAY()
                    ELSE JSON_ARRAY(JSON_OBJECT('resource', return_resource, 'target', return_qty, 'reserve', 0)) END
            SQL);
        $this->addSql('ALTER TABLE trade_routes MODIFY outbound_goods JSON NOT NULL, MODIFY return_goods JSON NOT NULL, DROP outbound_resource, DROP outbound_qty, DROP return_resource, DROP return_qty');
    }

    /** Nur die erste Ware je Richtung passt in die alten Spalten, der Mindestbestand geht verloren. */
    public function down(Schema $schema): void
    {
        $this->addSql("ALTER TABLE trade_routes ADD outbound_resource VARCHAR(32) NOT NULL DEFAULT '', ADD outbound_qty INT NOT NULL DEFAULT 0, ADD return_resource VARCHAR(32) DEFAULT NULL, ADD return_qty INT DEFAULT NULL");
        $this->addSql(<<<'SQL'
            UPDATE trade_routes SET
                outbound_resource = JSON_UNQUOTE(JSON_EXTRACT(outbound_goods, '$[0].resource')),
                outbound_qty = JSON_EXTRACT(outbound_goods, '$[0].target'),
                return_resource = JSON_UNQUOTE(JSON_EXTRACT(return_goods, '$[0].resource')),
                return_qty = JSON_EXTRACT(return_goods, '$[0].target')
            SQL);
        $this->addSql('ALTER TABLE trade_routes MODIFY outbound_resource VARCHAR(32) NOT NULL, MODIFY outbound_qty INT NOT NULL, DROP outbound_goods, DROP return_goods');
    }
}
