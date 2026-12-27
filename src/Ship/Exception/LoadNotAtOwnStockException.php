<?php

declare(strict_types=1);

namespace App\Ship\Exception;

use App\Ship\ValueObject\ShipId;
use DomainException;

/**
 * T-291: Fremde und freie Planeten und fremde Stationen geben nichts ab.
 */
final class LoadNotAtOwnStockException extends DomainException
{
    public function __construct(public readonly ShipId $shipId)
    {
        parent::__construct(sprintf('Ship "%s" is not at one of your planets or stations: cargo can only be loaded there', $shipId));
    }
}
