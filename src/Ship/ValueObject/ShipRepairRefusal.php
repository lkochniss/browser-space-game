<?php

declare(strict_types=1);

namespace App\Ship\ValueObject;

/** T-392: Warum eine Reparatur nicht beginnt. */
enum ShipRepairRefusal: string
{
    case NOT_DAMAGED = 'not_damaged';
    case ALREADY_REPAIRING = 'already_repairing';
    case IN_FLIGHT = 'in_flight';
    case NOT_AT_PLANET = 'not_at_planet';
    case NOT_OWN_PLANET = 'not_own_planet';
    case NO_SHIPYARD = 'no_shipyard';
    case ON_ROUTE = 'on_route';
    case SALVAGING = 'salvaging';
}
