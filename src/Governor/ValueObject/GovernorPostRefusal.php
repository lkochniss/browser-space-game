<?php

declare(strict_types=1);

namespace App\Governor\ValueObject;

/** T-348: Warum ein Gouverneur ein Amt nicht antreten oder niederlegen kann. */
enum GovernorPostRefusal: string
{
    case NOT_A_GOVERNOR = 'not_a_governor';
    case HOME_PLANET = 'home_planet';
    case PLANET_TAKEN = 'planet_taken';
    case NOT_IN_OFFICE = 'not_in_office';
}
