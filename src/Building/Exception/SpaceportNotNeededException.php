<?php

declare(strict_types=1);

namespace App\Building\Exception;

use DomainException;

/**
 * T-331: Der Heimatplanet zählt schon als Raumhafen, ein Gebäude dort wäre ohne Wirkung.
 */
final class SpaceportNotNeededException extends DomainException
{
    public function __construct()
    {
        parent::__construct('The home planet already counts as a spaceport, no building is needed.');
    }
}
