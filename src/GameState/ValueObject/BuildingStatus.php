<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

use App\Building\ValueObject\BuildingType;
use App\Resource\ValueObject\StorageKind;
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
        /** @var list<StorageKind> Lagerart je Stufe, nur beim Depot (T-257). */
        public array $storageKinds = [],
        /** Ende des laufenden Abrisses (T-261). */
        public ?DateTimeImmutable $demolishAt = null,
        /** T-201: Sekunden bis zum Ende von Bau, Ausbau oder Abriss, `null` wenn nichts mehr läuft. */
        public ?int $remainingSeconds = null,
    ) {
    }

    public function getRemainingLabel(): ?string
    {
        return $this->remainingSeconds === null ? null : DurationLabel::fromSeconds($this->remainingSeconds);
    }
}
