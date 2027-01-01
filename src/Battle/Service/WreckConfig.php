<?php

declare(strict_types=1);

namespace App\Battle\Service;

use App\Resource\ValueObject\ResourceType;
use App\Ship\ValueObject\ShipClass;

/** T-396: Schrott, den ein zerstörtes Schiff hinterlässt. Der Mk-Tier ändert nichts. */
final class WreckConfig
{
    /** @return array<string, int> ResourceType-Wert => Menge, ohne Nullen. NULL: Schiff ohne Kampfklasse */
    public static function scrapOf(?ShipClass $class): array
    {
        [$low, $medium, $high] = match ($class?->getFamily()) {
            null => [10, 0, 0],
            'frigate' => [20, 5, 0],
            'destroyer' => [30, 15, 2],
            'cruiser' => [40, 30, 8],
            'battleship' => [60, 50, 20],
            'carrier' => [60, 50, 25],
        };

        return array_filter([
            ResourceType::DEBRIS_LOW->value => $low,
            ResourceType::DEBRIS_MEDIUM->value => $medium,
            ResourceType::DEBRIS_HIGH->value => $high,
        ]);
    }
}
