<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Resource\ValueObject\ResourceId;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * T-338: Ohne Atemluft verbraucht die Bevölkerung Sauerstoff. Bestehende Kolonien dort und Kolonieschiffe auf dem Weg dorthin
 * bekommen einmalig Sauerstoff für 192 Ticks beim Bevölkerungslimit, wie eine Gründung.
 */
final class Version20261227000006 extends AbstractMigration
{
    private const HOSTILE = "('desert', 'ice', 'volcanic', 'barren', 'gas_giant')";

    public function getDescription(): string
    {
        return 'T-338: planets.oxygen_grant, one-time oxygen for colonies without breathable air';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('planets')->addColumn('oxygen_grant', 'integer', ['notnull' => false]);
    }

    public function postUp(Schema $schema): void
    {
        $colonies = $this->connection->fetchAllAssociative(
            'SELECT id, population_cap FROM planets WHERE player_id IS NOT NULL AND type IN ' . self::HOSTILE,
        );
        foreach ($colonies as ['id' => $planet, 'population_cap' => $cap]) {
            $grant = self::need((int) $cap);
            $this->connection->executeStatement('UPDATE planets SET oxygen_grant = ? WHERE id = ?', [$grant, $planet]);
            $given = $this->connection->executeStatement("UPDATE resources SET amount = amount + ? WHERE planet_id = ? AND type = 'oxygen'", [$grant, $planet]);
            if ($given === 0) {
                $this->connection->insert('resources', ['id' => (string) ResourceId::generate(), 'planet_id' => $planet, 'type' => 'oxygen', 'amount' => $grant]);
            }
        }

        $ships = $this->connection->fetchAllAssociative(
            "SELECT s.id, s.colony_supplies, p.population_cap FROM ships s
                JOIN fleets f ON f.id = s.fleet_id
                JOIN planets p ON p.id = COALESCE(f.route_destination_id, f.target_planet_id)
                WHERE s.type = 'colony_ship' AND f.colony_flight = 'outbound' AND p.type IN " . self::HOSTILE,
        );
        foreach ($ships as ['id' => $ship, 'colony_supplies' => $json, 'population_cap' => $cap]) {
            $supplies = json_decode($json ?? '[]', true, flags: JSON_THROW_ON_ERROR);
            $supplies['oxygen'] = ($supplies['oxygen'] ?? 0) + self::need((int) $cap);
            $this->connection->executeStatement('UPDATE ships SET colony_supplies = ? WHERE id = ?', [json_encode($supplies, JSON_THROW_ON_ERROR), $ship]);
        }
    }

    /** Der geschenkte Sauerstoff bleibt. */
    public function down(Schema $schema): void
    {
        $schema->getTable('planets')->dropColumn('oxygen_grant');
    }

    /** 0,1 je Einwohner und Tick, aufgerundet, für 192 Ticks. */
    private static function need(int $cap): int
    {
        return 192 * intdiv($cap + 9, 10);
    }
}
