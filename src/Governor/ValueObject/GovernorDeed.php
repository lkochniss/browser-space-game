<?php

declare(strict_types=1);

namespace App\Governor\ValueObject;

use App\Building\ValueObject\BuildingType;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use DateTimeImmutable;
use DateTimeZone;

/** T-348: Ein Eintrag im Bericht eines Gouverneurs: ein begonnener Bau oder eine angelegte Handelsroute. */
final readonly class GovernorDeed
{
    /** @param list<ResourceType> $goods */
    private function __construct(
        public int $timestamp,
        public GovernorNeed $need,
        public ?BuildingType $building = null,
        public int $level = 0,
        public ?StorageKind $storageKind = null,
        public ?string $targetPlanetId = null,
        public array $goods = [],
    ) {
    }

    public static function construction(DateTimeImmutable $at, GovernorNeed $need, GovernorProject $project): self
    {
        return new self($at->getTimestamp(), $need, $project->type, $project->level(), $project->storageKind);
    }

    public static function route(DateTimeImmutable $at, GovernorExport $export, GovernorNeed $need = GovernorNeed::EXPORT): self
    {
        return new self(
            $at->getTimestamp(),
            $need,
            targetPlanetId: (string) $export->target->getId(),
            goods: array_map(static fn ($good): ResourceType => $good->resource, $export->goods),
        );
    }

    public function at(): DateTimeImmutable
    {
        return (new DateTimeImmutable('@' . $this->timestamp))->setTimezone(new DateTimeZone(date_default_timezone_get()));
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            $data['at'],
            GovernorNeed::from($data['need']),
            isset($data['building']) ? BuildingType::from($data['building']) : null,
            $data['level'] ?? 0,
            isset($data['storage']) ? StorageKind::from($data['storage']) : null,
            $data['target'] ?? null,
            array_map(ResourceType::from(...), $data['goods'] ?? []),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter([
            'at' => $this->timestamp,
            'need' => $this->need->value,
            'building' => $this->building?->value,
            'level' => $this->level,
            'storage' => $this->storageKind?->value,
            'target' => $this->targetPlanetId,
            'goods' => array_map(static fn (ResourceType $type): string => $type->value, $this->goods),
        ]);
    }
}
