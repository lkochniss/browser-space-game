<?php

declare(strict_types=1);

namespace App\Planet\Exception;

use App\Planet\ValueObject\PlanetId;
use DomainException;

/**
 * T-294: Ein eigenes Kolonieschiff ist schon zu diesem Planeten unterwegs.
 */
final class ColonyFlightAlreadyUnderwayException extends DomainException
{
    public function __construct(PlanetId $targetPlanetId)
    {
        parent::__construct(sprintf('A colony ship of yours is already on its way to planet "%s"', $targetPlanetId));
    }
}
