<?php

declare(strict_types=1);

namespace App\Building\Service;

use App\Building\Exception\BuildingBeingDemolishedException;
use App\Building\Exception\BuildingMaxLevelReachedException;
use App\Building\Exception\BuildingNotFoundException;
use App\Building\Exception\BuildingUnderConstructionException;
use App\Building\Exception\BuildQueueFullException;
use App\Building\Exception\InsufficientPopulationException;
use App\Building\Exception\InsufficientResourcesException;
use App\Building\Exception\PlanetNotFoundException;
use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Building\ValueObject\BuildingCost;
use App\Building\ValueObject\BuildingId;
use App\Common\Interface\ClockInterface;
use App\Planet\Model\Planet;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Tick\Service\ConstructionCompletionService;
use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use DomainException;

readonly class UpgradeBuildingCommandService
{
    public function __construct(
        private EntityManagerInterface $em,
        private PlanetRepository $planetRepository,
        private BuildingCostConfig $costConfig,
        private BuildingDurationConfig $durationConfig,
        private ClockInterface $clock,
        private ConstructionSpeedResearchConfig $constructionSpeedResearch,
        private BuildQueueCapCalculator $queueCapCalculator,
        private StockLedger $stock,
        private ConstructionCompletionService $completion,
    ) {
    }

    public function __invoke(PlanetId $planetId, BuildingId $buildingId, ?StorageKind $storageKind = null): Building
    {
        $planet = $this->planetRepository->find($planetId);
        if ($planet === null) {
            throw new PlanetNotFoundException($planetId);
        }
        $this->completion->complete([$planet]);

        $building = $this->findBuilding($planet, $buildingId);
        if ($building === null) {
            throw new BuildingNotFoundException($planetId, $buildingId);
        }

        return $this->upgradeAt($planet, $building, $storageKind, $this->clock->now());
    }

    /** T-348: Derselbe Ausbau zu einer gegebenen Zeit, siehe `BuildBuildingCommandService::buildAt()`. */
    public function upgradeAt(Planet $planet, Building $building, ?StorageKind $storageKind, DateTimeImmutable $now): Building
    {
        $building->getType()->assertStorageKind($storageKind);

        $this->assertUpgradable($planet, $building, $now);
        $cost = $this->costConfig->getCost($building->getType(), $building->getLevel());
        $duration = $this->getDurationSeconds($planet, $building, $now);

        $this->debitResources($planet, $cost);
        $this->stock->bindPopulation($planet, $cost->populationCost, $building->getType()->keepsAlive());

        $building->raiseLevel($storageKind);
        $building->recordPaidLevel();
        $building->setFinishedAt($now->add(new DateInterval(sprintf('PT%dS', $duration))));
        // T-068: bei Defense-Building-Upgrade Max-HP wächst — HP auf neuen Max
        // füllen, damit Player nicht durch Upgrade "geschwächt" wird.
        $building->restoreFullHp();

        $planet->recalculatePopulationCap($now);

        $this->em->flush();

        return $building;
    }

    /** T-200: Warum der Ausbau gerade nicht geht, `null` wenn er geht. Ändert nichts. */
    public function findBlocker(Planet $planet, Building $building, ?DateTimeImmutable $now = null): ?DomainException
    {
        try {
            $this->assertUpgradable($planet, $building, $now ?? $this->clock->now());
        } catch (DomainException $e) {
            return $e;
        }

        return null;
    }

    /** Bauzeit der nächsten Stufe, mit allen Boni. */
    public function getDurationSeconds(Planet $planet, Building $building, DateTimeImmutable $now): int
    {
        $rawDuration = $this->durationConfig->getDurationSeconds($building->getType(), $building->getLevel());
        // T-063: PlanetType × Size Construction-Speed-Bonus
        $speedMulti = $planet->getEffectiveConstructionSpeedMultiplier($building->getType());
        // T-064: Forschungs-Bonus stackt multiplikativ
        $speedMulti *= $this->constructionSpeedResearch->getMultiplier($planet->getPlayer());
        // T-064b → T-172 Rename: Lokales Construction-Yard-Building stackt multiplikativ
        $speedMulti *= $planet->getConstructionYardSpeedMultiplier($now);

        return (int) max(1, round($rawDuration / $speedMulti));
    }

    private function assertUpgradable(Planet $planet, Building $building, DateTimeImmutable $now): void
    {
        $type = $building->getType();
        if ($type->isMaxLevel($building->getLevel())) {
            throw new BuildingMaxLevelReachedException($type, $type->getMaxLevel());
        }
        if ($building->isBeingDemolished()) {
            throw new BuildingBeingDemolishedException($building->getType(), $building->getId());
        }
        if (!$building->isReady($now)) {
            throw new BuildingUnderConstructionException($building->getType(), $building->getId());
        }

        $active = $planet->countActiveBuildJobs($now);
        $queueCap = $this->queueCapCalculator->compute($planet, $planet->getPlayer(), $now);
        if ($active >= $queueCap) {
            throw new BuildQueueFullException($active, $queueCap);
        }

        $cost = $this->costConfig->getCost($building->getType(), $building->getLevel());
        $this->checkResources($planet, $cost);
        $this->checkPopulation($planet, $cost, $building->getType());
    }

    private function findBuilding(Planet $planet, BuildingId $buildingId): ?Building
    {
        foreach ($planet->getBuildings() as $building) {
            if ($building->getId()->equals($buildingId)) {
                return $building;
            }
        }

        return null;
    }

    private function checkResources(Planet $planet, BuildingCost $cost): void
    {
        foreach ($cost->iterateResources() as [$resourceType, $required]) {
            $available = $this->getResourceAmount($planet, $resourceType);
            if ($available < $required) {
                throw new InsufficientResourcesException($resourceType, $required, $available);
            }
        }
    }

    private function checkPopulation(Planet $planet, BuildingCost $cost, BuildingType $type): void
    {
        // T-345: sonst bliebe eine verhungerte Kolonie ohne den Versorger, der ihr fehlt.
        if ($type->keepsAlive() && $planet->getPopulation()->isStarved()) {
            return;
        }

        $free = $planet->getPopulation()->getFree();
        if ($free < $cost->populationCost) {
            throw new InsufficientPopulationException($cost->populationCost, $free);
        }
    }

    private function debitResources(Planet $planet, BuildingCost $cost): void
    {
        foreach ($cost->iterateResources() as [$resourceType, $amount]) {
            $this->stock->debit($planet, $resourceType, $amount);
        }
    }

    private function getResourceAmount(Planet $planet, ResourceType $type): int
    {
        foreach ($planet->getResources() as $resource) {
            if ($resource->getType() === $type) {
                return $resource->getAmount();
            }
        }

        return 0;
    }
}
