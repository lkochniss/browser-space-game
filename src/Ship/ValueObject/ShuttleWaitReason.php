<?php

declare(strict_types=1);

namespace App\Ship\ValueObject;

/** T-397: Warum ein Schiff mit Pendelauftrag nicht weitermacht. */
enum ShuttleWaitReason
{
    /** Der Flug oder die Bergung geht gerade nicht, der Grund steht in `ShuttleWait::$cause`. */
    case FLIGHT;
    case STORAGE_FULL;
    case NEEDS_SPACEPORT;
    /** Im Laderaum liegt, was sich nicht als Rohstoff entladen lässt. */
    case HOLD_FULL;
    case TARGET_LOST;
    /** Im System des Felds gibt es keinen Planeten zum Anlegen. */
    case NO_PORT;
}
