<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

use App\Resource\ValueObject\ResourceType;
use App\Ship\ValueObject\ShipClass;
use App\Ship\ValueObject\ShipType;

/**
 * T-315: Ein Schiffstyp oder eine Klasse von Kampfschiffen (T-074), wie ihn ein Planet gerade anbietet.
 */
final readonly class ShipOption
{
    /**
     * @param list<array{resource: ResourceType, amount: int}> $resources
     * @param string|null                                      $blocker      Sperrgrund, NULL wenn der Bau gerade geht
     * @param list<string>                                     $storageHints
     */
    public function __construct(
        public ShipType|ShipClass $type,
        public array $resources,
        public int $population,
        public int $durationSeconds,
        public int $cargoVolume,
        public ?string $blocker,
        public array $storageHints,
    ) {
    }

    public function getDurationLabel(): string
    {
        return DurationLabel::fromSeconds($this->durationSeconds);
    }
}
