<?php

declare(strict_types=1);

namespace App\Discovery\Exception;

use App\SolarSystem\ValueObject\SolarSystemId;
use DomainException;

final class SystemNotDiscoveredException extends DomainException
{
    public function __construct(public readonly SolarSystemId $systemId)
    {
        parent::__construct(sprintf('System "%s" has not been discovered yet', $systemId));
    }
}
