<?php

declare(strict_types=1);

namespace App\Fleet\Exception;

use App\Fleet\ValueObject\FleetId;
use DomainException;

/**
 * T-307: Abbrechen lässt sich nur ein eigener Flug mit Zwischenstopps, solange die Etappe läuft oder die Flotte wartet, T-333: und
 * ein Flug zu oder von dem Rand eines Systems oder das Warten dort.
 */
final class NoFlightToAbortException extends DomainException
{
    public function __construct(FleetId $fleetId)
    {
        parent::__construct(sprintf('Fleet "%s" is neither at the rim of a system nor on a flight that can be aborted now', $fleetId));
    }
}
