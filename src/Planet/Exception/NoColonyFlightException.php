<?php

declare(strict_types=1);

namespace App\Planet\Exception;

use App\Fleet\ValueObject\FleetId;
use DomainException;

/**
 * T-294: Abbrechen lässt sich nur ein eigener Kolonieflug auf dem Hinweg.
 */
final class NoColonyFlightException extends DomainException
{
    public function __construct(FleetId $fleetId)
    {
        parent::__construct(sprintf('Fleet "%s" is not on its way to found a colony', $fleetId));
    }
}
