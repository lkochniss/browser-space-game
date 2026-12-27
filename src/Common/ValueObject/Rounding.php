<?php

declare(strict_types=1);

namespace App\Common\ValueObject;

/**
 * T-325: Auf- und Abrunden von Produkten und Summen mit Kommazahlen. `100 * (0.1 * 1.5)` ergibt als
 * Gleitkommazahl knapp mehr als 15, `ceil` machte daraus 16. Ein Rest in dieser Größenordnung gilt als
 * ganze Zahl, echte Bruchteile werden wie gewohnt gerundet.
 */
final class Rounding
{
    /** Erlaubte Abweichung: absolut für kleine Werte, relativ zur Größe für große. */
    private const ABSOLUTE_TOLERANCE = 1e-9;
    private const RELATIVE_TOLERANCE = 1e-15;

    public static function ceil(float $value): float
    {
        return ceil(self::snap($value));
    }

    public static function floor(float $value): float
    {
        return floor(self::snap($value));
    }

    private static function snap(float $value): float
    {
        $whole = round($value);
        $tolerance = max(self::ABSOLUTE_TOLERANCE, abs($value) * self::RELATIVE_TOLERANCE);

        return abs($value - $whole) <= $tolerance ? $whole : $value;
    }
}
