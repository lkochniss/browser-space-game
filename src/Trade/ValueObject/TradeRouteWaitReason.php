<?php

declare(strict_types=1);

namespace App\Trade\ValueObject;

/** T-341: Warum eine laufende Handelsroute gerade nicht weiterkommt. Den Satz dazu liefert `RefusalText::forWaitingRoute()`. */
enum TradeRouteWaitReason
{
    /** Die Route ist am Start, ihre Flotte liegt woanders. */
    case FLEET_AWAY;
    /** Die Flotte fliegt noch woanders hin oder kommt gerade zurück. */
    case FLEET_UNDERWAY;
    /** Vorrat fehlt, am Liegeplatz oder an einem Zwischenstopp. Einzelheiten in `cause`. */
    case SUPPLIES;
    case NOTHING_TO_LOAD;
    case TOO_LITTLE;
    case HOLD_FULL;
    case UNLOAD_STORAGE_FULL;
    case UNLOAD_NEEDS_SPACEPORT;
}
