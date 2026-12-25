<?php

declare(strict_types=1);

namespace App\Fleet\Exception;

use App\Fleet\ValueObject\FleetId;
use DomainException;

/**
 * T-333: Am Rand eines Systems ließe sich aus den Schiffen keine neue Flotte bilden, sie säßen fest.
 */
final class FleetAtRimException extends DomainException
{
    public function __construct(public readonly FleetId $fleetId)
    {
        parent::__construct(sprintf('Fleet "%s" is at the rim of a system: fly to one of your planets before disbanding it', $fleetId));
    }
}
