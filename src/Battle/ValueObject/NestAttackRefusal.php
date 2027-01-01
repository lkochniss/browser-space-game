<?php

declare(strict_types=1);

namespace App\Battle\ValueObject;

/** T-074: Warum ein Angriff auf ein Piratennest nicht geht. */
enum NestAttackRefusal: string
{
    case UNKNOWN_NEST = 'unknown_nest';
    case NOT_STANDING = 'not_standing';
    case NO_FLEET_IN_SYSTEM = 'no_fleet_in_system';
    case IN_TRANSIT = 'in_transit';
    case NO_WARSHIP = 'no_warship';
    case REPAIRING = 'repairing';
}
