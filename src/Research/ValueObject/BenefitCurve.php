<?php

declare(strict_types=1);

namespace App\Research\ValueObject;

/**
 * T-297, T-301: Nutzen einer Forschung ohne Stufengrenze (ADR „Unendliche Forschung"): die ersten Stufen
 * bringen viel, danach nähert er sich einer Obergrenze, die er nie erreicht.
 */
final class BenefitCurve
{
    /** Auf dieser Stufe ist die Hälfte der Obergrenze erreicht. */
    public const EARLY_HALF_LEVEL = 4;

    /** Höhere Stufen rechnen wie diese: kein Überlauf, die Grenzen bleiben unerreicht. */
    private const LEVEL_CAP = 1_000_000;

    /** Obergrenze mal L / (L + 4): ein Fünftel ab Stufe 1, die Hälfte ab Stufe 4. */
    public static function early(int $level, float $limit): float
    {
        $level = self::clamp($level);

        return $limit * $level / ($level + self::EARLY_HALF_LEVEL);
    }

    public static function clamp(int $level): int
    {
        return max(0, min(self::LEVEL_CAP, $level));
    }
}
