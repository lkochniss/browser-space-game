<?php

declare(strict_types=1);

namespace App\Fleet\Exception;

use App\Fleet\ValueObject\FleetRefusal;
use App\Ship\ValueObject\ShipId;
use DomainException;

final class InvalidFleetCompositionException extends DomainException
{
    public function __construct(
        string $reason,
        public readonly FleetRefusal $refusal,
        public readonly ?ShipId $shipId = null,
    ) {
        parent::__construct(sprintf('Invalid fleet composition: %s', $reason));
    }
}
