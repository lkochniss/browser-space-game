<?php

declare(strict_types=1);

namespace App\Tests\Playthrough;

/** How the settlers travel once the first foreign system (S1, "planet 2") is settled. Until then all games are equal. */
enum Scenario: string
{
    /** The colony ship flies alone from home, the game chooses the stopovers. */
    case ALONE = 'A';

    /** The same with one small transport full of water, food and oxygen. */
    case ESCORTED = 'B';

    /** By hand to an own planet on the way, refuel and take the settlers' provisions there, then fly on. */
    case BY_HAND = 'C';

    public function label(): string
    {
        return match ($this) {
            self::ALONE => 'Kolonieschiff allein, automatische Zwischenstopps',
            self::ESCORTED => 'wie A, dazu ein kleiner Transporter als Begleitung',
            self::BY_HAND => 'von Hand zu einem eigenen Planeten, dort tanken und beladen, dann weiter',
        };
    }
}
