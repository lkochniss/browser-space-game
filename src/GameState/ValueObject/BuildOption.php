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
        /** T-365: Stufe danach. */
        public int $level = 1,
        /** T-365: Der Auftrag stellt sich an, statt sofort zu starten. */
        public bool $queued = false,
    ) {
    }

    public function getDurationLabel(): string
    {
        return DurationLabel::fromSeconds($this->durationSeconds);
    }
}
