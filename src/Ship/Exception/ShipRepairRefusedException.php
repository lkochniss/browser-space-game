<?php

declare(strict_types=1);

namespace App\Ship\Exception;

use App\Ship\ValueObject\ShipRepairRefusal;

final class ShipRepairRefusedException extends \DomainException
{
    public function __construct(public readonly ShipRepairRefusal $reason)
    {
        parent::__construct(sprintf('Ship repair refused: %s', $reason->value));
    }
}
