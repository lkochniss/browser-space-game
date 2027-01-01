<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

use App\Building\ValueObject\BuildingType;
use App\Building\ValueObject\BuildJob;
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
        /** T-361: Zustand in Prozent, unter 100 ist das Gebäude beschädigt. */
        public int $condition = 100,
    ) {
    }

    /** T-365: Art des laufenden Auftrags. */
    public function getJob(): BuildJob
    {
        return match (true) {
            $this->demolishAt !== null => BuildJob::DEMOLISH,
            $this->level > 1 => BuildJob::UPGRADE,
            default => BuildJob::BUILD,
        };
    }

    public function getRemainingLabel(): ?string
    {
        return $this->remainingSeconds === null ? null : DurationLabel::fromSeconds($this->remainingSeconds);
    }
}
