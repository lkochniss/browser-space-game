<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

use App\Research\ValueObject\ResearchQueueItem;

/**
 * T-314: Alles für die Forschungsseite.
 */
final readonly class ResearchOverview
{
    /**
     * @param list<ResearchOption>                                                 $options
     * @param list<array{item: ResearchQueueItem, name: string, blocker: string|null}> $queue   blocker: warum der erste Eintrag wartet
     */
    public function __construct(
        public array $options,
        public array $queue,
        public int $queuePlaces,
    ) {
    }
}
