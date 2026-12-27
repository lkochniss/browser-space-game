<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;

/**
 * T-336: Ein Abriss, wie er gerade angeboten wird.
 */
final readonly class DemolishOption
{
    /**
     * @param list<array{resource: ResourceType, amount: int}> $refund
     * @param list<array{kind: StorageKind, volume: int}>      $lostStorage Lagerplatz, den das Gebäude mitnimmt
     */
    public function __construct(
        public array $refund,
        public int $population,
        public array $lostStorage,
        public int $durationSeconds,
        /** Sperrgrund, `null` wenn der Abriss gerade geht. */
        public ?string $blocker,
    ) {
    }

    public function getDurationLabel(): string
    {
        return DurationLabel::fromSeconds($this->durationSeconds);
    }
}
