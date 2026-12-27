<?php

declare(strict_types=1);

namespace App\Tick\ValueObject;

use DateTimeImmutable;

/**
 * Länge eines Welt-Ticks in Spielzeit.
 */
final class TickLength
{
    public const SECONDS = 900;

    /** Eine Dauer in Ticks, angebrochene zählen voll. */
    public static function ticksFor(int $seconds): int
    {
        return (int) ceil(max(0, $seconds) / self::SECONDS);
    }

    /**
     * T-302, T-271: Ganze Einheiten dieses Ticks. Über viele Ticks ergibt sich genau der Durchsatz, ohne
     * gespeicherten Rest: gezählt wird nach der Tick-Nummer seit 1970. Ohne Spielzeit abgerundet.
     */
    public static function unitsInTick(float $perTick, ?DateTimeImmutable $now): int
    {
        if ($now === null) {
            return (int) floor(round($perTick, 6));
        }
        $millionths = (int) round($perTick * 1_000_000);
        $tick = intdiv($now->getTimestamp(), self::SECONDS);

        return intdiv($millionths * ($tick + 1), 1_000_000) - intdiv($millionths * $tick, 1_000_000);
    }

    /**
     * T-241: Ertrag aus `$units` Einheiten, die bei `$perTick` je Tick anfallen, mal `$factor`. Gezählt wird nach den
     * verarbeiteten Einheiten, nicht nach Ticks: sonst träfe eine Anlage, die nur jeden zweiten Tick läuft, den Bonus
     * immer oder nie. Weicht `$units` vom Soll ab (Einsatz oder Platz knapp), zählt der Tick.
     */
    public static function yieldInTick(int $units, float $perTick, float $factor, ?DateTimeImmutable $now): int
    {
        if ($factor === 1.0) {
            return $units;
        }
        if ($now === null || $units !== self::unitsInTick($perTick, $now)) {
            return self::unitsInTick($units * $factor, $now);
        }
        $done = intdiv((int) round($perTick * 1_000_000) * intdiv($now->getTimestamp(), self::SECONDS), 1_000_000);
        $millionths = (int) round($factor * 1_000_000);

        return intdiv($millionths * ($done + $units), 1_000_000) - intdiv($millionths * $done, 1_000_000);
    }
}
