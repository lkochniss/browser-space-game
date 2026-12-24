<?php

declare(strict_types=1);

namespace App\Fleet\ValueObject;

use App\Ship\ValueObject\PropulsionType;

/**
 * T-295: Ein Antrieb mit seiner Effizienzstufe.
 */
final readonly class Drive
{
    public const MAX_EFFICIENCY = 10;

    /** Verbrauch ohne Effizienzforschung. */
    public const FULL_CONSUMPTION = 1000;

    private const SPEED_PER_LEVEL = 0.03;

    public function __construct(
        public PropulsionType $type,
        public int $efficiency = 0,
    ) {
    }

    public function getSpeedMultiplier(): float
    {
        return $this->type->getSpeedMultiplier() * (1 + self::SPEED_PER_LEVEL * $this->efficiency);
    }

    /** Verbrauch in Promille: minus 0,2 % mal Stufe zum Quadrat. */
    public function getConsumptionPermille(): int
    {
        return self::FULL_CONSUMPTION - 2 * $this->efficiency ** 2;
    }

    /** Verbrauch je Wasser, Nahrung und Sauerstoff für so viele Ticks Flug, aufgerundet. */
    public static function suppliesFor(int $ticks, int $consumptionPermille): int
    {
        return intdiv($ticks * $consumptionPermille + self::FULL_CONSUMPTION - 1, self::FULL_CONSUMPTION);
    }
}
