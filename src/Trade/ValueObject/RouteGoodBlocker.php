<?php

declare(strict_types=1);

namespace App\Trade\ValueObject;

/** T-341: Warum eine Handelsroute von einer Ware gerade nichts lädt. */
enum RouteGoodBlocker
{
    case TARGET_FILLED;
    /** T-349: Die Tagesmenge ist geliefert. */
    case DAY_DONE;
    case TARGET_STORAGE_FULL;
    case NEEDS_SPACEPORT;
    /** Ohne Raumhafen am Ziel landen nur ganze Fünfer, so viel ist nicht zu liefern. */
    case LESS_THAN_A_LOT;
    /** An der Quelle liegt nicht mehr als Mindestbestand und Tankbedarf. */
    case SOURCE_EMPTY;
}
