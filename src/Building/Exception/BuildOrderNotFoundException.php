<?php

declare(strict_types=1);

namespace App\Building\Exception;

use App\Building\ValueObject\BuildingId;
use DomainException;

/** T-365: Dieser Auftrag wartet nicht (mehr) in der Bauschlange des Planeten. */
class BuildOrderNotFoundException extends DomainException
{
    public function __construct(BuildingId $orderId)
    {
        parent::__construct(sprintf('Build order %s is not waiting on this planet.', $orderId));
    }
}
