<?php

declare(strict_types=1);

namespace App\Tick\ValueObject;

/**
 * T-201: Die im Web angebotenen Sprünge. Nur diese, freie Sekundenwerte nimmt das Web nicht an.
 */
enum TimeStep: string
{
    case QUARTER_HOUR = '15min';
    case HOUR = '1h';
    case FOUR_HOURS = '4h';
    case DAY = '1d';

    public function getSeconds(): int
    {
        return match ($this) {
            self::QUARTER_HOUR => 900,
            self::HOUR => 3600,
            self::FOUR_HOURS => 14400,
            self::DAY => 86400,
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::QUARTER_HOUR => '+15 min',
            self::HOUR => '+1 h',
            self::FOUR_HOURS => '+4 h',
            self::DAY => '+1 Tag',
        };
    }
}
