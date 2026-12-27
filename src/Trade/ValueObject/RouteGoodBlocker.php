<?php

declare(strict_types=1);

namespace App\Trade\ValueObject;

/** T-341: Warum eine Handelsroute von einer Ware gerade nichts lädt. */
enum RouteGoodBlocker
{
    case TARGET_FILLED;
    case TARGET_STORAGE_FULL;
    case NEEDS_SPACEPORT;
    /** An der Quelle liegt nicht mehr als Mindestbestand und Tankbedarf. */
    case SOURCE_EMPTY;
}
