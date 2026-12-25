<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

use App\Resource\ValueObject\StorageKind;

/** T-257: Belegung einer Lagerart in m³. */
readonly class StorageStatus
{
    public function __construct(
        public StorageKind $kind,
        public int $used,
        public int $capacity,
        /** @var list<DepotJobStatus> T-309: laufende Depot-Aufträge, der früheste zuerst. */
        public array $depotJobs = [],
    ) {
    }
}
