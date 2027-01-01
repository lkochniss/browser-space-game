<?php

declare(strict_types=1);

namespace App\Ship\Exception;

use App\Ship\ValueObject\ShipId;

/** T-392: Ein Schiff in der Werft fliegt, kämpft und birgt nicht und kommt in keine Flotte. */
final class ShipUnderRepairException extends \DomainException
{
    public function __construct(public readonly ShipId $shipId)
    {
        parent::__construct(sprintf('Ship %s is under repair.', $shipId));
    }
}
