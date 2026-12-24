<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * T-213: Schiffe kennen den Heimatplaneten ihrer Besatzung und die Herkunft der Passagiere.
 *
 * Bestehende Schiffe: Heimat ist der Liegeplatz, wenn dort eine Raumwerft steht, sonst der
 * Startplanet des Besitzers der Flotte bzw. des Liegeplatzes. Passagiere gelten nur ohne
 * Station im Spielstand als dort gebunden, sonst ist ihre Herkunft unbekannt.
 */
final class Version20261224000002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'T-213: ships.home_planet_id + ships.cargo_pop_origins';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable('ships');
        $table->addColumn('home_planet_id', 'string', ['length' => 36, 'fixed' => true, 'notnull' => false]);
        $table->addColumn('cargo_pop_origins', 'json', ['notnull' => false]);
        $table->addForeignKeyConstraint('planets', ['home_planet_id'], ['id']);
    }

    public function postUp(Schema $schema): void
    {
        $this->connection->executeStatement(<<<'SQL'
            UPDATE ships SET home_planet_id = COALESCE(
                (SELECT b.planet_id FROM buildings b WHERE b.planet_id = ships.planet_id AND b.type = 'shipyard' LIMIT 1),
                (SELECT h.id FROM planets h WHERE h.is_home_planet = 1 AND h.player_id = COALESCE(
                    (SELECT f.player_id FROM fleets f WHERE f.id = ships.fleet_id),
                    (SELECT d.player_id FROM planets d WHERE d.id = ships.planet_id)
                ) LIMIT 1),
                ships.planet_id
            )
            SQL);
        $this->connection->executeStatement(<<<'SQL'
            UPDATE ships SET cargo_pop_origins = JSON_OBJECT(home_planet_id, cargo_pop_count)
            WHERE cargo_pop_count > 0 AND home_planet_id IS NOT NULL
                AND NOT EXISTS (SELECT 1 FROM pois WHERE pois.type = 'station')
            SQL);
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable('ships');
        foreach ($table->getForeignKeys() as $name => $foreignKey) {
            if ($foreignKey->getLocalColumns() === ['home_planet_id']) {
                $table->removeForeignKey($name);
            }
        }
        $table->dropColumn('home_planet_id');
        $table->dropColumn('cargo_pop_origins');
    }
}
