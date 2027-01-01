<?php

declare(strict_types=1);

namespace App\Ship\ValueObject;

/** T-392 */
final readonly class ShipRepairCost
{
    /** @param array<string, int> $resources ResourceType-Wert => Menge */
    public function __construct(
        public array $resources,
        public int $seconds,
    ) {
    }
}
