<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

use App\Resource\ValueObject\ResourceType;

/**
 * T-361: Eine Reparatur, wie sie gerade angeboten wird.
 */
final readonly class RepairOption
{
    /**
     * @param list<array{resource: ResourceType, amount: int}> $resources
     * @param list<string>                                     $storageHints
     */
    public function __construct(
        public array $resources,
        /** Sperrgrund, `null` wenn die Reparatur gerade geht. */
        public ?string $blocker,
        public array $storageHints,
    ) {
    }
}
