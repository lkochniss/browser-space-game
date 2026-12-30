<?php

declare(strict_types=1);

namespace App\Discovery\Exception;

use App\SolarSystem\ValueObject\SolarSystemId;
use DomainException;

final class SystemAlreadyExploredException extends DomainException
{
    public function __construct(public readonly SolarSystemId $systemId)
    {
        parent::__construct(sprintf('System "%s" is already explored', $systemId));
    }
}
