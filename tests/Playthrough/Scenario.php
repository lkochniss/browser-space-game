<?php

declare(strict_types=1);

namespace App\Tests\Playthrough;

/** How the settlers travel once the first foreign system (S1, "planet 2") is settled. Until then A, B and C are equal. */
enum Scenario: string
{
    /** The colony ship flies alone from home, the game chooses the stopovers. */
    case ALONE = 'A';

    /** The same with one small transport full of water, food and oxygen. */
    case ESCORTED = 'B';

    /** By hand to an own planet on the way, refuel and take the settlers' provisions there, then fly on. */
    case BY_HAND = 'C';

    /** T-371: another goal, the Stargate up to stage 4, see `StargatePlayer`. Not part of the hopping comparison. */
    case STARGATE = 'T';

    /** Like A, and fights the weak pirate nest at home from the shipyard on, see `PiratePlayer`. */
    case PIRATES_FIRST = 'P';

    /** Like P, but only once the home colonies stand. */
    case PIRATES_LATER = 'Q';

    public function fightsPirates(): bool
    {
        return $this === self::PIRATES_FIRST || $this === self::PIRATES_LATER;
    }

    /** @return list<self> the scenarios that are compared with each other */
    public static function hopping(): array
    {
        return [self::ALONE, self::ESCORTED, self::BY_HAND];
    }

    public function label(): string
    {
        return match ($this) {
            self::ALONE => 'Kolonieschiff allein, automatische Zwischenstopps',
            self::ESCORTED => 'wie A, dazu ein kleiner Transporter als Begleitung',
            self::BY_HAND => 'von Hand zu einem eigenen Planeten, dort tanken und beladen, dann weiter',
            self::PIRATES_FIRST => 'wie A, dazu ab der Raumwerft das schwache Piratennest im Heimatsystem',
            self::PIRATES_LATER => 'wie P, aber erst nach den Heimatkolonien',
            self::STARGATE => 'Sternentor bis Stufe 4',
        };
    }
}
