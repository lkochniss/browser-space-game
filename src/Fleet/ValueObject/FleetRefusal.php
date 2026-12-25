<?php

declare(strict_types=1);

namespace App\Fleet\ValueObject;

/**
 * T-324: Warum sich aus einer Auswahl keine Flotte bilden lässt.
 */
enum FleetRefusal
{
    case PLAYER_NOT_FOUND;
    case SHIP_NOT_FOUND;
    case SHIP_NOT_READY;
    case SHIP_IN_FLEET;
    case SHIP_NOT_DOCKED;
    case SHIP_NOT_AT_OWN_PLANET;
    case DIFFERENT_PLANETS;
    /** T-328: Begleiter eines Kolonieschiffs. */
    case NOT_A_TRANSPORT;
}
