<?php

declare(strict_types=1);

namespace App\Fleet\ValueObject;

/** T-333: Abschnitte eines Flugs. Nur der Sprung nutzt den Sternenantrieb. */
enum FlightSegmentKind
{
    /** Von Planet zu Planet im selben System. */
    case IN_SYSTEM;
    /** Vom Planeten zum Rand seines Systems. */
    case TO_RIM;
    /** Vom Rand eines Systems zum Rand eines anderen. */
    case JUMP;
    /** Vom Rand des Systems zum Planeten. */
    case TO_PLANET;
}
