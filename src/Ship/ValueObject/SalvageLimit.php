<?php

declare(strict_types=1);

namespace App\Ship\ValueObject;

use App\Ship\Exception\InvalidSalvageLimitException;

/** T-405: Grenze einer Bergung, entweder eine Menge in Einheiten oder eine Dauer in Stunden Spielzeit. */
final readonly class SalvageLimit
{
    public const int MAX_AMOUNT = 1_000_000_000;
    public const int MAX_HOURS = 10_000;

    private function __construct(
        public ?int $amount,
        public ?int $hours,
    ) {
    }

    /** @throws InvalidSalvageLimitException */
    public static function amount(int $amount): self
    {
        return new self(self::checked($amount, self::MAX_AMOUNT), null);
    }

    /** @throws InvalidSalvageLimitException */
    public static function hours(int $hours): self
    {
        return new self(null, self::checked($hours, self::MAX_HOURS));
    }

    private static function checked(int $value, int $max): int
    {
        return $value >= 1 && $value <= $max ? $value : throw new InvalidSalvageLimitException($max);
    }
}
