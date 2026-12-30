<?php

declare(strict_types=1);

namespace App\Probe\Exception;

use App\Probe\ValueObject\ProbeType;
use DomainException;

/** T-363: Orbital- und Tiefensonde haben noch keine Wirkung. */
final class ProbeTypeNotAvailableException extends DomainException
{
    public function __construct(public readonly ProbeType $type)
    {
        parent::__construct(sprintf('Probe type "%s" has no use yet', $type->value));
    }
}
