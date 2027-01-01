<?php

declare(strict_types=1);

namespace App\Ship\ValueObject;

/** T-397: Warum sich kein Pendelauftrag geben lässt. */
enum ShuttleRefusal
{
    case TARGET_NOT_OWNED;
    case FLEET_NOT_ALONE;
}
