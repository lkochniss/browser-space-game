<?php

declare(strict_types=1);

namespace App\Ship\Command;

use App\Common\Interface\CommandInterface;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;

/**
 * T-392: Beginnt die Reparatur eines Schiffs an der Werft seines Planeten.
 *
 * @implements CommandInterface<Ship>
 */
class RepairShipCommand implements CommandInterface
{
    public function __construct(public ShipId $shipId)
    {
    }
}
