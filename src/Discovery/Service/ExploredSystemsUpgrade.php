<?php

declare(strict_types=1);

namespace App\Discovery\Service;

use App\Discovery\ValueObject\DiscoveryId;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;

/**
 * T-363: Einmal je altem Spielstand, für Demo und Migration: Systeme mit eigenem Planeten, eigenem Schiff oder Flugziel gelten als
 * erkundet. Alle anderen entdeckten bleiben nur entdeckt.
 */
final class ExploredSystemsUpgrade
{
    private const SYSTEMS_IN_USE = <<<'SQL'
        SELECT DISTINCT used.player_id, used.system_id FROM (
            SELECT player_id, solar_system_id AS system_id FROM planets
            UNION SELECT COALESCE(f.player_id, h.player_id), p.solar_system_id FROM ships s
                JOIN planets p ON p.id = s.planet_id
                LEFT JOIN fleets f ON f.id = s.fleet_id
                LEFT JOIN planets h ON h.id = s.home_planet_id
            UNION SELECT COALESCE(f.player_id, h.player_id), o.solar_system_id FROM ships s
                JOIN pois o ON o.id = s.station_id
                LEFT JOIN fleets f ON f.id = s.fleet_id
                LEFT JOIN planets h ON h.id = s.home_planet_id
            UNION SELECT player_id, origin_rim_id FROM fleets WHERE status = 'docked'
            UNION SELECT player_id, target_rim_id FROM fleets
            UNION SELECT player_id, route_rim_id FROM fleets
            UNION SELECT f.player_id, p.solar_system_id FROM fleets f JOIN planets p ON p.id = f.target_planet_id
            UNION SELECT f.player_id, p.solar_system_id FROM fleets f JOIN planets p ON p.id = f.route_destination_id
        ) used
        WHERE used.player_id IS NOT NULL AND used.system_id IS NOT NULL
        SQL;

    /**
     * Liest nur. Die Spalte `explored_at` muss es erst beim Ausführen geben.
     *
     * @return list<array{string, list<string>}> SQL und Werte
     */
    public static function statements(Connection $connection, DateTimeImmutable $now): array
    {
        $known = [];
        foreach ($connection->fetchAllAssociative('SELECT player_id, solar_system_id FROM player_system_discoveries') as $row) {
            $known[$row['player_id'] . $row['solar_system_id']] = true;
        }
        $at = $now->format('Y-m-d H:i:s');

        return array_map(
            static fn (array $row): array => isset($known[$row['player_id'] . $row['system_id']])
                ? ['UPDATE player_system_discoveries SET explored_at = ? WHERE player_id = ? AND solar_system_id = ?', [$at, $row['player_id'], $row['system_id']]]
                : [
                    'INSERT INTO player_system_discoveries (id, player_id, solar_system_id, discovered_at, explored_at) VALUES (?, ?, ?, ?, ?)',
                    [(string) DiscoveryId::generate(), $row['player_id'], $row['system_id'], $at, $at],
                ],
            $connection->fetchAllAssociative(self::SYSTEMS_IN_USE),
        );
    }
}
