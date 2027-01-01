<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

use App\Building\ValueObject\BuildingType;
use App\Building\ValueObject\BuildJob;
use App\Resource\ValueObject\StorageKind;

/** T-365: Ein wartender Auftrag der Bauschlange. */
readonly class BuildOrderStatus
{
    public function __construct(
        public string $id,
        public BuildJob $job,
        public BuildingType $type,
        /** Stufe nach dem Auftrag, beim Abriss die abgerissene. */
        public int $level,
        public ?StorageKind $storageKind,
        /** Nur beim ersten: warum er nicht startet, obwohl ein Bau frei ist. */
        public ?string $blocker,
    ) {
    }

    /** "Ausbau Eisenmine Stufe 6", beim Depot mit Lagerart. */
    public function getLabel(): string
    {
        return sprintf(
            '%s %s Stufe %d%s',
            $this->job->getLabel(),
            $this->type->getLabel(),
            $this->level,
            $this->storageKind === null ? '' : sprintf(' [%s]', $this->storageKind->getLabel()),
        );
    }
}
