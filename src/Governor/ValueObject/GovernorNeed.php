<?php

declare(strict_types=1);

namespace App\Governor\ValueObject;

/** T-348, T-349: Worum sich ein Gouverneur kümmert, das Wichtigste zuerst. */
enum GovernorNeed: string
{
    case POWER = 'power';
    case SUPPLY = 'supply';
    /** T-349: Was seine Lieferaufgabe braucht. */
    case TASK = 'task';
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
            self::TASK => 'Aufgabe',
            self::HOUSING => 'Wohnraum',
            self::STORAGE => 'Lager',
            self::MINING => 'Förderung',
            self::EXPORT => 'Überschuss',
        };
    }
}
