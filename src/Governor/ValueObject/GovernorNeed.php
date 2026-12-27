<?php

declare(strict_types=1);

namespace App\Governor\ValueObject;

/** T-348: Worum sich ein Gouverneur ohne Aufgabe kümmert, das Wichtigste zuerst. */
enum GovernorNeed: string
{
    case POWER = 'power';
    case SUPPLY = 'supply';
    case HOUSING = 'housing';
    case STORAGE = 'storage';
    case MINING = 'mining';
    case EXPORT = 'export';

    /** Ohne Strom und Versorger stirbt die Kolonie. Alles andere muss dafür etwas übrig lassen. */
    public function isSurvival(): bool
    {
        return $this === self::POWER || $this === self::SUPPLY;
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::POWER => 'Strom',
            self::SUPPLY => 'Versorgung',
            self::HOUSING => 'Wohnraum',
            self::STORAGE => 'Lager',
            self::MINING => 'Förderung',
            self::EXPORT => 'Überschuss',
        };
    }
}
