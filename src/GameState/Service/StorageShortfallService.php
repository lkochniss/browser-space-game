<?php

declare(strict_types=1);

namespace App\GameState\Service;

use App\GameState\ValueObject\StorageShortfall;
use App\Planet\Model\Planet;
use App\Resource\Service\ResourceVolumeConfig;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use DateTimeImmutable;

/**
 * T-263: Findet Kosten über der Lagergrenze. Ändert nichts.
 */
final class StorageShortfallService
{
    /**
     * @param iterable<Planet> $planets ein Planet, bei Forschungen alle Planeten des Spielers
     * @param array<string, int> $cost ResourceType-Wert => Menge
     * @param bool $onlyMissing nur Rohstoffe, deren Bestand die Kosten nicht deckt
     *
     * @return list<StorageShortfall>
     */
    public function find(iterable $planets, array $cost, DateTimeImmutable $now, bool $onlyMissing = false): array
    {
        $shortfalls = [];
        // T-357: Die Anteile ergeben zusammen 100 %, also muss alles Schüttgut der Kosten nebeneinander passen.
        $bulk = 0.0;
        foreach ($cost as $value => $required) {
            $resource = ResourceType::from($value);
            if ($resource->getStorageKind() === StorageKind::BULK) {
                $bulk += $required * ResourceVolumeConfig::getMultiForResource($resource);
            }
        }
        $bulkCapacity = 0;
        foreach ($planets as $planet) {
            $bulkCapacity += $planet->getStorageVolumeCapacity(StorageKind::BULK, $now);
        }
        foreach ($cost as $value => $required) {
            $resource = ResourceType::from($value);
            $kind = $resource->getStorageKind();
            $limit = 0;
            $full = 0;
            $stock = 0;
            foreach ($planets as $planet) {
                $limit += $planet->getStorageLimitQuantity($resource, $now);
                $full += $planet->getStorageCapacityQuantity($resource, $now);
                $stock += $planet->getResourceAmount($resource);
            }
            if ($required <= $limit || ($onlyMissing && $stock >= $required)) {
                continue;
            }
            $shortfalls[] = new StorageShortfall($resource, $kind, $required, $limit, $kind === StorageKind::BULK ? $bulk <= $bulkCapacity : $full >= $required);
        }

        return $shortfalls;
    }
}
