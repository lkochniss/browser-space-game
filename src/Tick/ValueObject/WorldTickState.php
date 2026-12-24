<?php

declare(strict_types=1);

namespace App\Tick\ValueObject;

/**
 * T-209: Stand der Welt-Ticks. Tick n ist bei `startedAt + n × Intervall` fällig, der erste ist Tick 1.
 */
final readonly class WorldTickState
{
    public function __construct(
        /** Unix-Zeit in Spielzeit. */
        public int $startedAt,
        public int $lastTick,
        public string $seed,
    ) {
    }

    /** Nummer des letzten Ticks, der zu dieser Zeit fällig ist. */
    public function lastDueTick(int $timestamp, int $intervalSeconds): int
    {
        return max(0, intdiv($timestamp - $this->startedAt, $intervalSeconds));
    }

    public function timestampOf(int $tick, int $intervalSeconds): int
    {
        return $this->startedAt + $tick * $intervalSeconds;
    }
}
