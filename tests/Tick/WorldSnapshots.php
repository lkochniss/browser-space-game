<?php

declare(strict_types=1);

namespace App\Tests\Tick;

use App\Common\Service\AdjustableClock;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Spielstand sichern, zurückspielen und vergleichen, für Tests zur Gleichheit von langen und kurzen Sprüngen (T-209, T-290).
 *
 * @property EntityManagerInterface $em
 * @property AdjustableClock        $clock
 */
trait WorldSnapshots
{
    /** @return array<string, list<array<string, mixed>>> */
    private function dump(): array
    {
        $connection = $this->em->getConnection();
        $tables = $connection->createSchemaManager()->listTableNames();
        sort($tables);
        $dump = [];
        foreach ($tables as $table) {
            $dump[$table] = $connection->fetchAllAssociative('SELECT * FROM ' . $table);
        }

        return $dump;
    }

    /** @param array<string, list<array<string, mixed>>> $dump */
    private function restore(array $dump, DateTimeImmutable $now): void
    {
        $connection = $this->em->getConnection();
        $connection->executeStatement('PRAGMA foreign_keys = OFF');
        foreach ($dump as $table => $rows) {
            $connection->executeStatement('DELETE FROM ' . $table);
            foreach ($rows as $row) {
                $connection->insert($table, $row);
            }
        }
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $this->clock->reset($now);
    }

    /**
     * Ohne die IDs der Zeilen, die ein Tick selbst anlegt: sie sind zufällig und ohne Bedeutung.
     *
     * @param array<string, list<array<string, mixed>>> $dump
     *
     * @return array<string, list<string>>
     */
    private function comparable(array $dump): array
    {
        $result = [];
        foreach ($dump as $table => $rows) {
            $result[$table] = array_map(static function (array $row) use ($table): string {
                if (in_array($table, ['active_research', 'player_research', 'player_system_discoveries', 'pois', 'resources'], true)) {
                    unset($row['id']);
                }

                return json_encode($row, JSON_THROW_ON_ERROR);
            }, $rows);
            sort($result[$table]);
        }

        return $result;
    }
}
