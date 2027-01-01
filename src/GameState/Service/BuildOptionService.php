<?php

declare(strict_types=1);

namespace App\GameState\Service;

use App\Building\Service\BuildBuildingCommandService;
use App\Building\Service\BuildingCostConfig;
use App\Building\Service\BuildQueueService;
use App\Building\Service\DemolishBuildingCommandService;
use App\Building\Service\DemolitionRefund;
use App\Building\Service\RepairBuildingCommandService;
use App\Building\Service\UpgradeBuildingCommandService;
use App\Building\Model\Building;
use App\Building\ValueObject\BuildingCost;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\ClockInterface;
use App\GameState\ValueObject\BuildOption;
use App\GameState\ValueObject\DemolishOption;
use App\GameState\ValueObject\PlanetBuildOptions;
use App\GameState\ValueObject\RepairOption;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\Resource\ValueObject\StorageKind;
use DateTimeImmutable;
use DomainException;

/**
 * T-200: Kosten, Bauzeit und Sperrgrund für Neubau und Ausbau, ab T-336 auch Rückgabe und Sperre des Abrisses, ab T-361 die Reparatur. Alle Werte und Regeln kommen
 * aus den Bau-Services, hier wird nur zusammengestellt. Nur lesend.
 */
readonly class BuildOptionService
{
    public function __construct(
        private BuildBuildingCommandService $buildService,
        private UpgradeBuildingCommandService $upgradeService,
        private DemolishBuildingCommandService $demolishService,
        private BuildQueueService $queue,
        private DemolitionRefund $demolitionRefund,
        private RepairBuildingCommandService $repairService,
        private BuildingCostConfig $costConfig,
        private StorageShortfallService $shortfalls,
        private RefusalText $refusals,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return array<string, PlanetBuildOptions> Planeten-ID => Optionen
     */
    public function forPlayer(Player $player): array
    {
        $now = $this->clock->now();
        $options = [];
        foreach ($player->getPlanets() as $planet) {
            $queued = !$this->queue->startsAtOnce($planet, $now);
            $builds = [];
            foreach (BuildingType::cases() as $type) {
                $builds[] = $this->option(
                    $planet,
                    $type,
                    $this->costConfig->getCost($type),
                    $this->buildService->getDurationSeconds($planet, $type, $now),
                    $this->buildService->findBlocker($planet, $type),
                    $now,
                    1,
                    $queued,
                );
            }

            $upgrades = [];
            foreach ($planet->getBuildings() as $building) {
                $level = $this->upgradeService->plannedLevel($planet, $building);
                if ($building->isBeingDemolished() || $building->getType()->isMaxLevel($level)) {
                    continue;
                }
                $upgrades[(string) $building->getId()] = $this->option(
                    $planet,
                    $building->getType(),
                    $this->costConfig->getCost($building->getType(), $level),
                    $this->upgradeService->getDurationSeconds($planet, $building, $now),
                    $this->upgradeService->findBlocker($planet, $building),
                    $now,
                    $level + 1,
                    $queued || !$building->isReady($now),
                );
            }

            $demolitions = [];
            $repairs = [];
            foreach ($planet->getBuildings() as $building) {
                if ($building->isReady($now) && !$building->isBeingDemolished()) {
                    $demolitions[(string) $building->getId()] = $this->demolishOption($planet, $building, $now);
                    if ($building->getOverallCondition() < 100) {
                        $repairs[(string) $building->getId()] = $this->repairOption($planet, $building, $now);
                    }
                }
            }

            $options[(string) $planet->getId()] = new PlanetBuildOptions($builds, $upgrades, $demolitions, $repairs);
        }

        return $options;
    }

    private function repairOption(Planet $planet, Building $building, DateTimeImmutable $now): RepairOption
    {
        $cost = $this->repairService->getCost($building);
        $resources = [];
        foreach ($cost->iterateResources() as [$resource, $amount]) {
            $resources[] = ['resource' => $resource, 'amount' => $amount];
        }
        $blocker = $this->repairService->findBlocker($planet, $building);

        return new RepairOption($resources, $blocker === null ? null : $this->refusals->for($blocker), $this->storageHints($planet, $cost, $now));
    }

    private function demolishOption(Planet $planet, Building $building, DateTimeImmutable $now): DemolishOption
    {
        $refund = $this->demolitionRefund->of($building);
        $resources = [];
        foreach ($refund->iterateResources() as [$resource, $amount]) {
            $resources[] = ['resource' => $resource, 'amount' => $amount];
        }
        $lostStorage = [];
        foreach (StorageKind::cases() as $kind) {
            $volume = $building->getBuiltStorageVolume($kind);
            if ($volume > 0) {
                $lostStorage[] = ['kind' => $kind, 'volume' => $volume];
            }
        }
        $blocker = $this->demolishService->findBlocker($planet, $building);

        return new DemolishOption(
            $resources,
            $refund->populationCost,
            $lostStorage,
            $this->demolishService->getDurationSeconds($planet, $building, $now),
            $blocker === null ? null : $this->refusals->for($blocker),
        );
    }

    private function option(
        Planet $planet,
        BuildingType $type,
        BuildingCost $cost,
        int $duration,
        ?DomainException $blocker,
        DateTimeImmutable $now,
        int $level,
        bool $queued,
    ): BuildOption {
        $resources = [];
        foreach ($cost->iterateResources() as [$resource, $amount]) {
            $resources[] = ['resource' => $resource, 'amount' => $amount];
        }

        return new BuildOption(
            $type,
            $resources,
            $cost->populationCost,
            $duration,
            $blocker === null ? null : $this->refusals->for($blocker),
            $this->storageHints($planet, $cost, $now),
            $level,
            $queued,
        );
    }

    /**
     * @return list<string>
     */
    public function storageHints(Planet $planet, BuildingCost $cost, DateTimeImmutable $now): array
    {
        return array_map(
            static fn ($shortfall): string => $shortfall->hint($shortfall->resource->getLabel()),
            $this->shortfalls->find([$planet], $cost->resources, $now, onlyMissing: true),
        );
    }
}
