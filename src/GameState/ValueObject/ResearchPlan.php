<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

use App\Resource\ValueObject\ResourceType;

/**
 * T-314: Stufe, Kosten und Dauer, mit denen eine Forschung gestartet oder vorgemerkt würde.
 */
final readonly class ResearchPlan
{
    /**
     * @param list<array{resource: ResourceType, amount: int}> $resources
     * @param list<string>                                     $storageHints
     */
    public function __construct(
        public int $targetLevel,
        public array $resources,
        public int $durationSeconds,
        public array $storageHints,
    ) {
    }

    public function getDurationLabel(): string
    {
        return DurationLabel::fromSeconds($this->durationSeconds);
    }
}
