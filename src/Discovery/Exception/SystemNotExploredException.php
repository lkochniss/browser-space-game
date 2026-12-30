<?php

declare(strict_types=1);

namespace App\Discovery\Exception;

use App\SolarSystem\ValueObject\SolarSystemId;
use DomainException;

/** T-363: Ziel eines Flugs oder einer Kolonie in einem System, das noch keine Sonde erkundet hat. */
final class SystemNotExploredException extends DomainException
{
    public function __construct(public readonly SolarSystemId $systemId)
    {
        parent::__construct(sprintf('System "%s" has not been explored by a probe yet', $systemId));
    }
}
