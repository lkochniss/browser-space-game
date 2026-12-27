<?php

declare(strict_types=1);

namespace App\Trade\ValueObject;

use App\Fleet\Exception\InterSystemTravelLockedException;
use App\Fleet\Exception\JumpRangeExceededException;
use App\Ship\Exception\FlightOutOfRangeException;

/** T-290: Warum eine Handelsroute pausiert. Den Satz dazu liefert `RefusalText::forPausedRoute()`. */
enum TradeRoutePauseReason: string
{
    case PLAYER = 'player';
    /** Flug abgebrochen oder vom Spieler woanders hingeschickt. */
    case FLEET_ELSEWHERE = 'fleet_elsewhere';
    /** Die Flotte liegt richtig, aber der Planet gehört dem Spieler nicht mehr. */
    case PLANET_LOST = 'planet_lost';
    case DRIVE_MISSING = 'drive_missing';
    case OUT_OF_RANGE = 'out_of_range';
    /** T-348: Dem Planeten des Gouverneurs werden die Versorger knapp, die Route verbraucht dort Vorrat. Er setzt sie selbst fort. */
    case GOVERNOR = 'governor';
    /** Unerwarteter Fehler, Einzelheiten stehen im Log. */
    case ERROR = 'error';

    public static function fromFailure(\Throwable $e): self
    {
        return match (true) {
            $e instanceof InterSystemTravelLockedException => self::DRIVE_MISSING,
            $e instanceof JumpRangeExceededException, $e instanceof FlightOutOfRangeException => self::OUT_OF_RANGE,
            default => self::ERROR,
        };
    }
}
