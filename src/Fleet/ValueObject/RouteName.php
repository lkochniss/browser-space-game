<?php

declare(strict_types=1);

namespace App\Fleet\ValueObject;

/**
 * T-332: Wofür eine vorgeschlagene Route die beste ist. Eine Route kann mehrere Namen haben.
 */
enum RouteName: string
{
    case FASTEST = 'fastest';

    /** Der knappste Stopp behält nach dem Tanken den größten Vorrat. */
    case SURPLUS = 'surplus';

    case FEWEST_STOPS = 'fewest_stops';

    public function getLabel(): string
    {
        return match ($this) {
            self::FASTEST => 'Schnellste',
            self::SURPLUS => 'Größter Überschuss',
            self::FEWEST_STOPS => 'Wenigste Stopps',
        };
    }
}
