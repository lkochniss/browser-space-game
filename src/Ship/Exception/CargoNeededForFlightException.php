<?php

declare(strict_types=1);

namespace App\Ship\Exception;

use App\Resource\ValueObject\ResourceType;
use DomainException;

/** T-350: Die Fracht ist Vorrat für den Flug oder den Heimweg der Flotte. */
final class CargoNeededForFlightException extends DomainException
{
    public function __construct(public readonly ResourceType $resource, public readonly int $allowed)
    {
        parent::__construct(sprintf('Fleet needs %s for its flight: only %d may be jettisoned', $resource->value, $allowed));
    }
}
