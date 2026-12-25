<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * T-333: Umlaufbahnen für vorhandene Planeten wie `PlanetOrbitService` (Heimat 5, sonst zufällig 1 bis 7). Flotten an und auf dem
 * Weg zu nicht eigenen Planeten bekommen den längeren Heimweg in den Tank: höchstens 16 Ticks je Ende bei Tempo 0,6, also 2 × 27.
 */
final class Version20261225000002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'T-333: fill planets.orbit, longer way home for fleets away from own planets';
    }

    public function up(Schema $schema): void
    {
        $free = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, solar_system_id, is_home_planet FROM planets ORDER BY is_home_planet DESC') as $planet) {
            $system = (string) $planet['solar_system_id'];
            if (($free[$system] ?? []) === []) {
                $free[$system] = range(1, 7);
                shuffle($free[$system]);
            }
            $orbit = (bool) $planet['is_home_planet'] ? 5 : $free[$system][0];
            $free[$system] = array_values(array_diff($free[$system], [$orbit]));
            $this->addSql('UPDATE planets SET orbit = ? WHERE id = ?', [$orbit, $planet['id']]);
        }

        $this->addSql(<<<'SQL'
            UPDATE ships SET supply_water = supply_water + 54, supply_food = supply_food + 54, supply_oxygen = supply_oxygen + 54
            WHERE fleet_id IN (
                SELECT f.id FROM fleets f
                JOIN planets p ON p.id = CASE WHEN f.status = 'in_transit' THEN f.target_planet_id ELSE f.origin_planet_id END
                WHERE p.player_id IS NULL OR p.player_id <> f.player_id
            )
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('UPDATE planets SET orbit = NULL');
    }
}
