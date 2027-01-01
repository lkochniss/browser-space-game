<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

use App\Planet\ValueObject\PlanetSize;
use App\Planet\ValueObject\PlanetType;

readonly class PlanetStatus
{
    /**
     * @param array<string, int>   $resources ResourceType-Wert => Menge
     * @param list<BuildingStatus> $buildings
     */
    public function __construct(
        public string $id,
        public PlanetType $type,
        public PlanetSize $size,
        public ?string $systemName,
        public int $populationTotal,
        public int $populationCap,
        public int $populationAssigned,
        public array $resources,
        public array $buildings,
        /** T-365: laufende Bauaufträge, in alten Spielständen kurz mehr als erlaubt. */
        public int $buildsRunning,
        public int $buildsRunningCap,
        /** @var list<BuildOrderStatus> T-365: wartende Bauaufträge in Startreihenfolge */
        public array $buildQueue,
        /** T-365: So viele Aufträge dürfen warten. */
        public int $buildQueueCap,
        public int $buildingSlotsUsed,
        public int $buildingSlotCap,
        public int $powerProduced,
        public int $powerConsumed,
        /** Unter 1.0 läuft die Produktion gedrosselt. */
        public float $powerRatio,
        /** T-271: Arbeiter, die alle Gebäude zusammen brauchen, ohne geschenkte Startgebäude. */
        public int $workerDemand,
        /** T-271: Unter 1.0 laufen Förderung und Verarbeitung gedrosselt, Versorger und Strom nicht. */
        public float $workforceRatio,
        /** @var list<StorageStatus> je Lagerart */
        public array $storages,
        /** @var list<StorageLimitStatus> je Rohstoff */
        public array $storageLimits,
        /** @var list<SupplyWarning> T-259 */
        public array $supplyWarnings,
        /** @var array<string, int> T-338: BuildingType-Wert der Versorger => Ertrag in Prozent auf diesem Planetentyp */
        public array $supplyPercent,
        /** T-348: Die Heimat bekommt keinen Gouverneur. */
        public bool $isHome,
    ) {
    }

    /** @return list<BuildingStatus> T-365: laufende Aufträge, der nächste fertige zuerst */
    public function getRunningBuildings(): array
    {
        $running = array_values(array_filter(
            $this->buildings,
            static fn (BuildingStatus $building): bool => $building->remainingSeconds !== null,
        ));
        usort($running, static fn (BuildingStatus $a, BuildingStatus $b): int => $a->remainingSeconds <=> $b->remainingSeconds);

        return $running;
    }

    public function isHome(): bool
    {
        return $this->isHome;
    }

    public function isPowerLow(): bool
    {
        return $this->powerRatio < 1.0;
    }

    public function isWorkforceLow(): bool
    {
        return $this->workforceRatio < 1.0;
    }
}
