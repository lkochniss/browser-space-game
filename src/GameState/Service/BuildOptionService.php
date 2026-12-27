<?php

declare(strict_types=1);

namespace App\GameState\Service;

use App\Building\Service\BuildBuildingCommandService;
use App\Building\Service\BuildingCostConfig;
use App\Building\Service\UpgradeBuildingCommandService;
use App\Building\ValueObject\BuildingCost;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\ClockInterface;
use App\GameState\ValueObject\BuildOption;
use App\GameState\ValueObject\PlanetBuildOptions;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use DateTimeImmutable;
use DomainException;

/**
 * T-200: Kosten, Bauzeit und Sperrgrund für Neubau und Ausbau. Alle Werte und Regeln kommen
 * aus den Bau-Services, hier wird nur zusammengestellt. Nur lesend.
 */
readonly class BuildOptionService
{
    public function __construct(
        private BuildBuildingCommandService $buildService,
        private UpgradeBuildingCommandService $upgradeService,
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
            $builds = [];
            foreach (BuildingType::cases() as $type) {
                $builds[] = $this->option(
                    $planet,
                    $type,
                    $this->costConfig->getCost($type),
                    $this->buildService->getDurationSeconds($planet, $type, $now),
                    $this->buildService->findBlocker($planet, $type),
                    $now,
                );
            }

            $upgrades = [];
            foreach ($planet->getBuildings() as $building) {
                if (!$building->isReady($now) || $building->isBeingDemolished() || $building->getType()->isMaxLevel($building->getLevel())) {
                    continue;
                }
                $upgrades[(string) $building->getId()] = $this->option(
                    $planet,
                    $building->getType(),
                    $this->costConfig->getCost($building->getType(), $building->getLevel()),
                    $this->upgradeService->getDurationSeconds($planet, $building, $now),
                    $this->upgradeService->findBlocker($planet, $building),
                    $now,
                );
            }

            $options[(string) $planet->getId()] = new PlanetBuildOptions($builds, $upgrades);
        }

        return $options;
    }

    private function option(
        Planet $planet,
        BuildingType $type,
        BuildingCost $cost,
        int $duration,
        ?DomainException $blocker,
        DateTimeImmutable $now,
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
