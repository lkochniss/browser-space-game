<?php

declare(strict_types=1);

namespace App\Trade\ValueObject;

/** T-341: Warum sich eine Handelsroute nicht anlegen lässt. */
enum TradeRouteRefusal
{
    case SAME_PLANET;
    case PLANET_NOT_OWNED;
    case SHIP_NOT_DOCKED;
    case NOT_A_TRANSPORT;
    case CARGO_TOO_SMALL;
    case NO_GOODS;
    /** Eine Menge ohne Ware. */
    case GOOD_MISSING;
    case TOO_MANY_GOODS;
    case DUPLICATE_GOOD;
    case SAME_GOOD_BOTH_WAYS;
    case INVALID_TARGET;
    case INVALID_RESERVE;
}
