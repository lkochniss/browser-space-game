<?php

declare(strict_types=1);

namespace App\Fleet\Exception;

use App\Fleet\ValueObject\FleetId;
use DomainException;

/**
 * T-335: Eine neue Flotte braucht einen eigenen Planeten. Anderswo säßen Schiffe ohne Flotte fest.
 */
final class FleetNotAtOwnPlanetException extends DomainException
{
    public function __construct(public readonly FleetId $fleetId)
    {
        parent::__construct(sprintf('Fleet "%s" is not at one of your planets: its ships could never leave without a fleet', $fleetId));
    }
}
