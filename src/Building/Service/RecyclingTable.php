<?php

declare(strict_types=1);

namespace App\Building\Service;

use App\Resource\ValueObject\ResourceType;

/**
 * T-021 Wahrscheinlichkeits-Tabelle für Recycling-Output pro DEBRIS-Tier.
 *
 * Per Trümmer-Unit (1 DEBRIS_LOW etc.) wird ein gewichtetes Resource-Sample
 * gezogen. `null` als Output bedeutet "nichts gewonnen".
 * T-396: Die Gewichte sind Prozent. Erzeugnisse fallen auch ohne ihre Forschung.
 */
class RecyclingTable
{
    /**
     * @return list<array{weight: int, output: ?ResourceType, minAmount: int, maxAmount: int}>
     */
    public function entries(ResourceType $debrisType): array
    {
        return match ($debrisType) {
            ResourceType::DEBRIS_LOW => [
                ['weight' => 40, 'output' => ResourceType::IRON_ORE,      'minAmount' => 5, 'maxAmount' => 15],
                ['weight' => 20, 'output' => ResourceType::COPPER_ORE,    'minAmount' => 3, 'maxAmount' => 10],
                ['weight' => 18, 'output' => ResourceType::COAL,          'minAmount' => 3, 'maxAmount' => 10],
                ['weight' => 8,  'output' => ResourceType::IRON_BAR,      'minAmount' => 1, 'maxAmount' => 3],
                ['weight' => 4,  'output' => ResourceType::COPPER_BAR,    'minAmount' => 1, 'maxAmount' => 2],
                ['weight' => 10, 'output' => null,                        'minAmount' => 0, 'maxAmount' => 0],
            ],
            ResourceType::DEBRIS_MEDIUM => [
                ['weight' => 30, 'output' => ResourceType::IRON_BAR,      'minAmount' => 3, 'maxAmount' => 8],
                ['weight' => 20, 'output' => ResourceType::SILICON,       'minAmount' => 5, 'maxAmount' => 15],
                ['weight' => 18, 'output' => ResourceType::STEEL,         'minAmount' => 2, 'maxAmount' => 5],
                ['weight' => 12, 'output' => ResourceType::TITANIUM_ORE,  'minAmount' => 2, 'maxAmount' => 5],
                ['weight' => 8,  'output' => ResourceType::COPPER_BAR,    'minAmount' => 2, 'maxAmount' => 5],
                ['weight' => 5,  'output' => ResourceType::CHIP,          'minAmount' => 1, 'maxAmount' => 2],
                ['weight' => 2,  'output' => ResourceType::COMPOSITE,     'minAmount' => 1, 'maxAmount' => 1],
                ['weight' => 5,  'output' => null,                        'minAmount' => 0, 'maxAmount' => 0],
            ],
            ResourceType::DEBRIS_HIGH => [
                ['weight' => 25, 'output' => ResourceType::STEEL,         'minAmount' => 5, 'maxAmount' => 12],
                ['weight' => 20, 'output' => ResourceType::TITANIUM_BAR,  'minAmount' => 2, 'maxAmount' => 6],
                ['weight' => 15, 'output' => ResourceType::COMPOSITE,     'minAmount' => 1, 'maxAmount' => 3],
                ['weight' => 15, 'output' => ResourceType::URANIUM_ORE,   'minAmount' => 3, 'maxAmount' => 8],
                ['weight' => 12, 'output' => ResourceType::CHIP,          'minAmount' => 1, 'maxAmount' => 3],
                ['weight' => 8,  'output' => ResourceType::ALUMINUM_BAR,  'minAmount' => 3, 'maxAmount' => 8],
                ['weight' => 3,  'output' => ResourceType::SHIELD_MODULE, 'minAmount' => 1, 'maxAmount' => 1],
                ['weight' => 2,  'output' => null,                        'minAmount' => 0, 'maxAmount' => 0],
            ],
            default => [],
        };
    }
}
