<?php

declare(strict_types=1);

namespace App\Tick\Service;

use App\Tick\Model\WorldTicks;
use App\Tick\ValueObject\WorldTickState;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use LogicException;

/**
 * T-209: Gespeicherter Stand der Welt-Ticks. Wie bei StoredClock bewusst DBAL statt Entity:
 * EntityManager::clear() verwirft nichts, und claim() ist atomar.
 */
readonly class WorldTickStore
{
    public function __construct(private Connection $connection)
    {
    }

    /**
     * Beginnt die Zählung zu dieser Spielzeit. Ohne Wirkung, wenn sie schon läuft.
     */
    public function start(DateTimeImmutable $now): void
    {
        if ($this->find() !== null) {
            return;
        }
        try {
            $this->connection->insert('world_ticks', [
                'id' => WorldTicks::ID,
                'started_at' => $now->getTimestamp(),
                'last_tick' => 0,
                'seed' => bin2hex(random_bytes(16)),
            ]);
        } catch (UniqueConstraintViolationException) {
            // Ein anderer Prozess hat die Zählung gerade begonnen.
        }
    }

    public function get(): WorldTickState
    {
        return $this->find() ?? throw new LogicException('Die Welt-Ticks haben noch nicht begonnen.');
    }

    /**
     * Belegt den Tick in der laufenden Transaktion. FALSE, wenn er nicht der nächste ist, weil ihn
     * schon ein anderer Prozess verarbeitet hat.
     */
    public function claim(int $tick): bool
    {
        return $this->connection->executeStatement(
            'UPDATE world_ticks SET last_tick = ? WHERE id = ? AND last_tick = ?',
            [$tick, WorldTicks::ID, $tick - 1],
        ) === 1;
    }

    /**
     * Sperrt den Stand bis zum Ende der laufenden Transaktion, ohne ihn zu ändern.
     */
    public function lock(): void
    {
        $this->connection->executeStatement(
            'UPDATE world_ticks SET last_tick = last_tick WHERE id = ?',
            [WorldTicks::ID],
        );
    }

    /** Der Stand, ohne laufende Zählung `null`. */
    public function find(): ?WorldTickState
    {
        $row = $this->connection->fetchAssociative(
            'SELECT started_at, last_tick, seed FROM world_ticks WHERE id = ?',
            [WorldTicks::ID],
        );

        return $row === false
            ? null
            : new WorldTickState((int) $row['started_at'], (int) $row['last_tick'], (string) $row['seed']);
    }
}
