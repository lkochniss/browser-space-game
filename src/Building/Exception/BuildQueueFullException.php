<?php

declare(strict_types=1);

namespace App\Building\Exception;

use DomainException;

/** T-365: Alle Warteplätze der Bauschlange dieses Planeten sind belegt. */
class BuildQueueFullException extends DomainException
{
    public function __construct(public readonly int $waiting, public readonly int $places)
    {
        parent::__construct(sprintf('Build queue full: %d of %d waiting places taken.', $waiting, $places));
    }
}
