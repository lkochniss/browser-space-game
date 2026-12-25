<?php

declare(strict_types=1);

namespace App\Research\ValueObject;

/**
 * T-324: Warum eine Laborauswahl nicht geht.
 */
enum LabRefusal
{
    case PRIMARY_NOT_OWNED;
    case PRIMARY_NOT_READY;
    case BOOSTER_NOT_OWNED;
    case BOOSTER_NOT_READY;
    case PRIMARY_IN_BOOSTERS;
    case DUPLICATE_BOOSTER;
}
