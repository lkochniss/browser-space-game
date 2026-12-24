<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

use App\Building\ValueObject\BuildingType;
use App\Resource\ValueObject\ResourceType;

/**
 * T-200: Ein Neubau oder Ausbau, wie er gerade angeboten wird.
 */
final readonly class BuildOption
{
    /**
     * @param list<array{resource: ResourceType, amount: int}> $resources
     * @param list<string>                                     $storageHints
     */
    public function __construct(
        public BuildingType $type,
        public array $resources,
        public int $population,
        public int $durationSeconds,
        /** Sperrgrund, `null` wenn die Aktion gerade geht. */
        public ?string $blocker,
        public array $storageHints,
    ) {
    }

    public function getDurationLabel(): string
    {
        $parts = [];
        foreach (['h' => intdiv($this->durationSeconds, 3600), 'min' => intdiv($this->durationSeconds, 60) % 60, 's' => $this->durationSeconds % 60] as $unit => $value) {
            if ($value > 0) {
                $parts[] = $value . ' ' . $unit;
            }
        }

        return implode(' ', $parts);
    }
}
