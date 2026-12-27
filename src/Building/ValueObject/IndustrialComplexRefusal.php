<?php

declare(strict_types=1);

namespace App\Building\ValueObject;

/** T-340: Warum auf einem Planeten kein Industriekomplex stehen kann. */
enum IndustrialComplexRefusal
{
    case HOME_PLANET;
    case NEEDS_SPACEPORT;
    case HAS_MINES;
}
