<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

use App\Building\ValueObject\BuildingType;
use DateTimeImmutable;

readonly class BuildingStatus
{
    public function __construct(
        public string $id,
        public BuildingType $type,
        public int $level,
        public bool $ready,
        /** NULL = ohne Bauzeit, sofort fertig. */
        public ?DateTimeImmutable $finishedAt,
    ) {
    }
}
