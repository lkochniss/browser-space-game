<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Discovery\Service\ExploredSystemsUpgrade;
use DateTimeImmutable;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** T-363: Eigene Migration, die Spalte aus der vorigen muss es schon geben. */
final class Version20261230000002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'T-363: systems with own planets, ships or flight targets count as explored';
    }

    public function up(Schema $schema): void
    {
        foreach (ExploredSystemsUpgrade::statements($this->connection, new DateTimeImmutable()) as [$sql, $values]) {
            $this->addSql($sql, $values);
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('UPDATE player_system_discoveries SET explored_at = NULL');
    }
}
