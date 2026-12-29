<?php

declare(strict_types=1);

namespace App\Trade\ValueObject;

/** T-358: Woher eine Handelsroute den Vorrat für einen Abflug nimmt. */
enum RouteDeparture: string
{
    /** Von der Quelle: Vorrat für Hin- und Rückflug, was nicht in den Tank passt, als Fracht. */
    case ROUND_TRIP = 'round_trip';
    /** Einzelfahrt oder nachgeschickte Flotte: wie ein Flug von Hand. */
    case ONE_WAY = 'one_way';
    /** Vom Ziel: nur, was an Bord ist. Der Kolonie wird nichts genommen. */
    case WAY_BACK = 'way_back';
}
