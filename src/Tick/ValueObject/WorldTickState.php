<?php

declare(strict_types=1);

namespace App\Tick\ValueObject;

use DateTimeImmutable;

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

    /**
     * Ende der Tick-Sekunde: die Datenbank speichert keine Bruchteile, ein im Speicher noch genaues
     * "fertig um 12:15:00,4" gehört zum Tick um 12:15:00. Zeitzone wie `$now`.
     */
    public function timeOf(int $tick, int $intervalSeconds, DateTimeImmutable $now): DateTimeImmutable
    {
        return $now
            ->setTimestamp($this->timestampOf($tick, $intervalSeconds))
            ->modify('+999999 microseconds');
    }

    /** Seed für die Zufallszahlen dieses Ticks. */
    public function seedFor(int $tick): string
    {
        return $this->seed . ':' . $tick;
    }
}
