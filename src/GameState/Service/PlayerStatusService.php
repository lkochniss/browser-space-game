<?php

declare(strict_types=1);

namespace App\GameState\Service;

use App\Building\Service\BuildQueueCapCalculator;
use App\Common\Interface\ClockInterface;
use App\GameState\ValueObject\BuildingStatus;
use App\GameState\ValueObject\PlanetStatus;
use App\GameState\ValueObject\PlayerStatus;
use App\GameState\ValueObject\StorageLimitStatus;
use App\GameState\ValueObject\StorageStatus;
use App\Planet\Model\Planet;
use App\Planet\Service\PlayerPlanetCapCalculator;
use App\Player\Exception\PlayerNotFoundException;
use App\Player\Model\Player;
use App\Player\Repository\PlayerRepository;
use App\Player\ValueObject\PlayerId;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use DateTimeImmutable;

/**
 * T-198: Statusdaten eines Spielers als View-Objekte für Konsole und Web.
 * Nur lesend, ohne Formatierung.
 */
readonly class PlayerStatusService
{
    public function __construct(
        private PlayerRepository $playerRepository,
        private PlayerPlanetCapCalculator $planetCapCalculator,
        private BuildQueueCapCalculator $queueCapCalculator,
        private ClockInterface $clock,
        private SupplyForecastService $supplyForecast,
    ) {
    }

    public function getStatus(PlayerId $playerId): PlayerStatus
    {
        $player = $this->playerRepository->find($playerId)
            ?? throw new PlayerNotFoundException($playerId);
        $now = $this->clock->now();

        $planets = [];
        foreach ($player->getPlanets() as $planet) {
            $planets[] = $this->planetStatus($planet, $player, $now);
        }

        return new PlayerStatus(
            playerId: (string) $player->getId(),
            now: $now,
            planetsUsed: $this->planetCapCalculator->currentUsage($player),
            planetCap: $this->planetCapCalculator->compute($player),
            planets: $planets,
        );
    }

    private function planetStatus(Planet $planet, Player $player, DateTimeImmutable $now): PlanetStatus
    {
        $resources = [];
        foreach ($planet->getResources() as $resource) {
            $resources[$resource->getType()->value] = $resource->getAmount();
        }

        $buildings = [];
        foreach ($planet->getBuildings() as $building) {
            $buildings[] = new BuildingStatus(
                id: (string) $building->getId(),
                type: $building->getType(),
                level: $building->getLevel(),
                ready: $building->isReady($now),
                finishedAt: $building->getFinishedAt(),
                storageKinds: $building->getStorageKinds(),
                demolishAt: $building->getDemolishAt(),
                remainingSeconds: $this->secondsUntil($building->getDemolishAt() ?? $building->getFinishedAt(), $now),
            );
        }

        $population = $planet->getPopulation();

        return new PlanetStatus(
            id: (string) $planet->getId(),
            type: $planet->getType(),
            size: $planet->getSize(),
            systemName: $planet->getSolarSystem()?->getName(),
            populationTotal: $population->getTotal(),
            populationCap: $population->getCap(),
            populationAssigned: $population->getAssigned(),
            resources: $resources,
            buildings: $buildings,
            buildQueueUsed: $planet->countActiveBuildJobs($now),
            buildQueueCap: $this->queueCapCalculator->compute($planet, $player, $now),
            buildingSlotsUsed: $planet->getBuildingSlotsUsed(),
            buildingSlotCap: $planet->getBuildingSlotCap(),
            powerProduced: $planet->getPowerProduced($now),
            powerConsumed: $planet->getPowerConsumed($now),
            powerRatio: $planet->getPowerThrottleRatio($now),
            storages: array_map(
                static fn (StorageKind $kind): StorageStatus => new StorageStatus(
                    $kind,
                    $planet->getStorageVolumeUsed($kind),
                    $planet->getStorageVolumeCapacity($kind, $now),
                ),
                StorageKind::cases(),
            ),
            storageLimits: array_map(
                static fn (ResourceType $type): StorageLimitStatus => new StorageLimitStatus(
                    $type,
                    $planet->getStorageLimitPercent($type),
                    $resources[$type->value] ?? 0,
                    $planet->getStorageLimitQuantity($type, $now),
                    $planet->hasCustomStorageLimit($type),
                ),
                ResourceType::cases(),
            ),
            supplyWarnings: $this->supplyForecast->getWarnings($planet, $now),
        );
    }

    private function secondsUntil(?DateTimeImmutable $end, DateTimeImmutable $now): ?int
    {
        $seconds = ($end?->getTimestamp() ?? 0) - $now->getTimestamp();

        return $seconds > 0 ? $seconds : null;
    }
}
