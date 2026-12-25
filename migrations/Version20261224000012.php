<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * T-329: Schon gebaute kleine Transporter bekommen den größeren Laderaum.
 */
final class Version20261224000012 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'T-329: cargo_volume_capacity of small transporters 100 -> 200';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE ships SET cargo_volume_capacity = 200 WHERE type = 'transport_small' AND cargo_volume_capacity = 100");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE ships SET cargo_volume_capacity = 100 WHERE type = 'transport_small' AND cargo_volume_capacity = 200");
    }
}
