<?php

declare(strict_types=1);

namespace App\Tests\Governor;

use App\Ship\ValueObject\ShipType;

/** T-349 */
final class GovernorTaskLargeFreighterTest extends GovernorTaskMatrixTestCase
{
    protected function shipType(): ShipType
    {
        return ShipType::TRANSPORT_LARGE;
    }
}
