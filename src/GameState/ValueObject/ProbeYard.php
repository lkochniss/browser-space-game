<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

use App\Resource\ValueObject\ResourceType;

/**
 * T-363: Ein eigener Planet mit Sondenlabor und was eine Systemsonde dort kostet.
 */
final readonly class ProbeYard
{
    /**
     * @param list<array{resource: ResourceType, amount: int}> $resources
     * @param string|null                                      $blocker      Sperrgrund, NULL wenn der Bau gerade geht
     * @param list<string>                                     $storageHints
     */
    public function __construct(
        public string $planetId,
        public string $planet,
        public array $resources,
        public int $durationSeconds,
        public ?string $blocker,
        public array $storageHints,
    ) {
    }

    public function getDurationLabel(): string
    {
        return DurationLabel::fromSeconds($this->durationSeconds);
    }
}
