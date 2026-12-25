<?php

declare(strict_types=1);

namespace App\Ship\Exception;

use App\Ship\ValueObject\ShipId;
use DomainException;

/**
 * T-335: Die Fracht kann der Vorrat für den Heimweg sein und bleibt auf fremden und freien Planeten an Bord.
 */
final class UnloadNotAtOwnPlanetException extends DomainException
{
    public function __construct(public readonly ShipId $shipId)
    {
        parent::__construct(sprintf('Ship "%s" is not at one of your planets: cargo can only be unloaded there', $shipId));
    }
}
