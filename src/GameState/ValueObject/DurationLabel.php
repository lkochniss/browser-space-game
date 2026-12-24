<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

/**
 * T-201: Dauer als Text, z. B. "1 h 5 min 30 s". Für Bauzeit und Restzeit.
 */
final class DurationLabel
{
    public static function fromSeconds(int $seconds): string
    {
        $parts = [];
        foreach (['h' => intdiv($seconds, 3600), 'min' => intdiv($seconds, 60) % 60, 's' => $seconds % 60] as $unit => $value) {
            if ($value > 0) {
                $parts[] = $value . ' ' . $unit;
            }
        }

        return implode(' ', $parts);
    }
}
