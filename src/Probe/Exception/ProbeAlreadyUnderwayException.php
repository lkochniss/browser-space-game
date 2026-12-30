<?php

declare(strict_types=1);

namespace App\Probe\Exception;

use App\SolarSystem\ValueObject\SolarSystemId;
use DomainException;

final class ProbeAlreadyUnderwayException extends DomainException
{
    public function __construct(public readonly SolarSystemId $systemId)
    {
        parent::__construct(sprintf('A probe is already on its way to system "%s"', $systemId));
    }
}
