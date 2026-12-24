<?php

declare(strict_types=1);

namespace App\Common\Service;

use App\Common\Exception\InvalidTimeAdvanceException;
use App\Common\Interface\AdvanceableClockInterface;
use App\Common\Interface\ClockInterface;
use App\Common\Model\WorldClock;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * T-199: Weltuhr. Spielzeit = echte Zeit + gespeicherter Offset.
 *
 * Der Offset wird bei jedem Aufruf gelesen, nie zwischengespeichert: Konsole und
 * Web laufen gleichzeitig auf demselben Spielstand. Bewusst DBAL statt Entity,
 * damit das Erhöhen atomar ist und EntityManager::clear() nichts verwirft.
 */
readonly class StoredClock implements AdvanceableClockInterface
{
    /** Datenbank und DateTime-Formate können nur vierstellige Jahre, der Rest ist Reserve für Bauzeiten. */
    private const LATEST_GAME_TIME = '9000-01-01 00:00:00 UTC';

    public function __construct(
        private Connection $connection,
        #[Autowire(service: SystemClock::class)]
        private ClockInterface $realClock,
    ) {
    }

    public function now(): DateTimeImmutable
    {
        return $this->realClock->now()->modify(sprintf('+%d seconds', $this->offsetSeconds()));
    }

    public function advanceSeconds(int $seconds): void
    {
        if ($seconds <= 0) {
            throw InvalidTimeAdvanceException::notPositive($seconds);
        }
        $latest = (new DateTimeImmutable(self::LATEST_GAME_TIME))->getTimestamp();
        if ($seconds > $latest - $this->now()->getTimestamp()) {
            throw InvalidTimeAdvanceException::tooFar($seconds);
        }

        if ($this->increaseOffset($seconds)) {
            return;
        }
        try {
            $this->connection->insert('world_clock', ['id' => WorldClock::ID, 'offset_seconds' => $seconds]);
        } catch (UniqueConstraintViolationException) {
            // Ein anderer Prozess hat die Zeile gerade angelegt.
            $this->increaseOffset($seconds);
        }
    }

    private function increaseOffset(int $seconds): bool
    {
        return $this->connection->executeStatement(
            'UPDATE world_clock SET offset_seconds = offset_seconds + ? WHERE id = ?',
            [$seconds, WorldClock::ID],
        ) > 0;
    }

    private function offsetSeconds(): int
    {
        try {
            return (int) $this->connection->fetchOne(
                'SELECT offset_seconds FROM world_clock WHERE id = ?',
                [WorldClock::ID],
            );
        } catch (TableNotFoundException) {
            // Spielstand von vor T-199: wurde nie gespeichert vorgespult.
            return 0;
        }
    }
}
