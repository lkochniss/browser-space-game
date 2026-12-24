<?php

declare(strict_types=1);

namespace App\Fleet\ValueObject;

use App\Ship\ValueObject\PropulsionType;

/**
 * T-295: Ein Antrieb mit seiner Effizienzstufe.
 * T-297: Die Stufe hat keine Grenze, der Nutzen nähert sich nur einer festen (ADR „Unendliche Forschung").
 */
final readonly class Drive
{
    /** Verbrauch ohne Effizienzforschung. */
    public const FULL_CONSUMPTION = 1000;

    /** Tempo plus 100 % mal L / (L + 23). */
    private const MAX_SPEED_BONUS = 1.0;
    private const SPEED_HALF_LEVEL = 23;

    /** Verbrauch minus 40 % mal L² / (L² + 100), in Promille. */
    private const MAX_SAVING_PERMILLE = 400;
    private const SAVING_HALF_LEVEL_SQUARED = 100;

    /** Höhere Stufen rechnen wie diese: kein Überlauf, die Grenzen bleiben unerreicht. */
    private const CURVE_LEVEL_CAP = 1_000_000;

    public function __construct(
        public PropulsionType $type,
        public int $efficiency = 0,
    ) {
    }

    public function getSpeedMultiplier(): float
    {
        $level = $this->curveLevel();

        return $this->type->getSpeedMultiplier()
            * (1 + self::MAX_SPEED_BONUS * $level / ($level + self::SPEED_HALF_LEVEL));
    }

    /** Verbrauch in Promille, die Ersparnis auf ganze Promille abgerundet. */
    public function getConsumptionPermille(): int
    {
        $squared = $this->curveLevel() ** 2;

        return self::FULL_CONSUMPTION
            - intdiv(self::MAX_SAVING_PERMILLE * $squared, $squared + self::SAVING_HALF_LEVEL_SQUARED);
    }

    /** Verbrauch je Wasser, Nahrung und Sauerstoff für so viele Ticks Flug, aufgerundet. */
    public static function suppliesFor(int $ticks, int $consumptionPermille): int
    {
        return intdiv($ticks * $consumptionPermille + self::FULL_CONSUMPTION - 1, self::FULL_CONSUMPTION);
    }

    private function curveLevel(): int
    {
        return max(0, min(self::CURVE_LEVEL_CAP, $this->efficiency));
    }
}
