<?php

declare(strict_types=1);

namespace App\Fleet\Exception;

use App\Fleet\ValueObject\FleetId;
use DomainException;

/**
 * T-307: Abbrechen lässt sich nur ein eigener Flug mit Zwischenstopps, solange die Etappe läuft oder die Flotte wartet.
 */
final class NoFlightToAbortException extends DomainException
{
    public function __construct(FleetId $fleetId)
    {
        parent::__construct(sprintf('Fleet "%s" is not on a flight with stopovers that can be aborted now', $fleetId));
    }
}
