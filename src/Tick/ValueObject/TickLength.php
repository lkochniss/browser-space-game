<?php

declare(strict_types=1);

namespace App\Tick\ValueObject;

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
}
