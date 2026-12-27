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
}
