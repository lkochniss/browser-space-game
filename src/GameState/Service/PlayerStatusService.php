<?php

declare(strict_types=1);

namespace App\GameState\Service;

use App\Building\Service\BuildQueueCapCalculator;
use App\Building\Service\BuildQueueStarter;
use App\Building\ValueObject\BuildJob;
use App\GameState\ValueObject\BuildOrderStatus;
use App\Building\Service\Workforce;
use App\Common\Interface\ClockInterface;
use App\GameState\ValueObject\BuildingStatus;
use App\GameState\ValueObject\DepotJobStatus;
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
use App\Resource\Service\RenewableProductionConfig;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Tick\Service\TickPreviewService;
use App\Tick\ValueObject\PlanetTickPreview;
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
        private TickPreviewService $tickPreview,
        private Workforce $workforce,
        private RenewableProductionConfig $renewables,
        private BuildQueueStarter $buildQueue,
        private RefusalText $refusals,
    ) {
    }

    public function getStatus(PlayerId $playerId): PlayerStatus
    {
        $player = $this->playerRepository->find($playerId)
            ?? throw new PlayerNotFoundException($playerId);
        $now = $this->clock->now();

        $previews = $this->tickPreview->preview($player, $now);
        $planets = [];
        foreach ($player->getPlanets() as $planet) {
            $planets[] = $this->planetStatus($planet, $player, $previews[(string) $planet->getId()], $now);
        }

        return new PlayerStatus(
            playerId: (string) $player->getId(),
            now: $now,
            planetsUsed: $this->planetCapCalculator->currentUsage($player),
            planetCap: $this->planetCapCalculator->compute($player),
            planets: $planets,
        );
    }

    private function planetStatus(
        Planet $planet,
        Player $player,
        PlanetTickPreview $preview,
        DateTimeImmutable $now,
    ): PlanetStatus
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
                condition: $building->getOverallCondition(),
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
            buildsRunning: $planet->countActiveBuildJobs($now),
            buildsRunningCap: $this->queueCapCalculator->running($player),
            buildQueue: $this->buildQueue($planet, $player, $now),
            buildQueueCap: $this->queueCapCalculator->waiting($player),
            buildingSlotsUsed: $planet->getBuildingSlotsUsed(),
            buildingSlotCap: $planet->getEffectiveBuildingSlotCap($now),
            powerProduced: $planet->getPowerProduced($now),
            powerConsumed: $planet->getPowerConsumed($now),
            powerRatio: $planet->getPowerThrottleRatio($now),
            workerDemand: $this->workforce->demandOf($planet, $now),
            workforceRatio: $this->workforce->ratioOf($planet, $now),
            storages: array_map(
                fn (StorageKind $kind): StorageStatus => new StorageStatus(
                    $kind,
                    $planet->getStorageVolumeUsed($kind),
                    $planet->getStorageVolumeCapacity($kind, $now),
                    $this->depotJobs($planet, $kind, $now),
                ),
                StorageKind::cases(),
            ),
            storageLimits: array_map(
                static fn (ResourceType $type): StorageLimitStatus => new StorageLimitStatus(
                    $type,
                    $planet->getStorageLimitPercent($type),
                    $resources[$type->value] ?? 0,
                    $planet->getStorageLimitQuantity($type, $now),
                    // T-357: Beim Verteilen bekommt jedes Schüttgut einen Wert, 0 % ohne Bestand ist keine Zeile wert.
                    $planet->hasCustomStorageLimit($type) && ($type->getStorageKind() !== StorageKind::BULK || $planet->getStorageLimitPercent($type) > 0),
                    $preview->changeOf($type),
                    $preview->pauseOf($type),
                ),
                ResourceType::cases(),
            ),
            supplyWarnings: $this->supplyForecast->getWarnings($planet, $now),
            supplyPercent: $this->renewables->getPercentByBuilding($planet->getType()),
            isHome: $planet->isHomePlanet(),
        );
    }

    /** @return list<BuildOrderStatus> */
    private function buildQueue(Planet $planet, Player $player, DateTimeImmutable $now): array
    {
        $hasFreeCrew = $planet->countActiveBuildJobs($now) < $this->queueCapCalculator->running($player);
        $levels = [];
        $queue = [];
        foreach ($planet->getBuildOrders() as $order) {
            $building = $order->findBuilding();
            $level = $building?->getLevel() ?? 1;
            if ($order->getJob() === BuildJob::UPGRADE && $building !== null) {
                $id = (string) $building->getId();
                $level = $levels[$id] = ($levels[$id] ?? $level) + 1;
            }
            $blocker = $hasFreeCrew && $queue === [] ? $this->buildQueue->findBlocker($order, $now) : null;
            $queue[] = new BuildOrderStatus(
                (string) $order->getId(),
                $order->getJob(),
                $order->getType(),
                $level,
                $order->getStorageKind(),
                $blocker === null ? null : $this->refusals->for($blocker),
            );
        }

        return $queue;
    }

    /**
     * T-309: Laufende Depot-Aufträge einer Lagerart. Die Art des Auftrags ist die der obersten Stufe.
     *
     * @return list<DepotJobStatus>
     */
    private function depotJobs(Planet $planet, StorageKind $kind, DateTimeImmutable $now): array
    {
        $jobs = [];
        foreach ($planet->getBuildings() as $building) {
            $kinds = $building->getStorageKinds();
            if (end($kinds) !== $kind || $building->isBeingDemolished() || $building->isReady($now)) {
                continue;
            }
            $finishedAt = $building->getFinishedAt();
            $jobs[] = new DepotJobStatus(
                (string) $building->getId(),
                $planet->getStorageVolumeCapacity($kind, $finishedAt),
                (int) $this->secondsUntil($finishedAt, $now),
            );
        }
        usort($jobs, static fn (DepotJobStatus $a, DepotJobStatus $b): int => $a->remainingSeconds <=> $b->remainingSeconds);

        return $jobs;
    }

    private function secondsUntil(?DateTimeImmutable $end, DateTimeImmutable $now): ?int
    {
        $seconds = ($end?->getTimestamp() ?? 0) - $now->getTimestamp();

        return $seconds > 0 ? $seconds : null;
    }
}
