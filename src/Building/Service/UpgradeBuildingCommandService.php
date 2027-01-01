<?php

declare(strict_types=1);

namespace App\Building\Service;

use App\Building\Exception\BuildingBeingDemolishedException;
use App\Building\Exception\BuildingMaxLevelReachedException;
use App\Building\Exception\BuildingNotFoundException;
use App\Building\Exception\BuildingUnderConstructionException;
use App\Building\Exception\InsufficientPopulationException;
use App\Building\Exception\InsufficientResourcesException;
use App\Building\Exception\PlanetNotFoundException;
use App\Building\Exception\BuildingOrderWaitingException;
use App\Building\Exception\ConstructionBusyException;
use App\Building\Exception\BuildingWithoutEffectException;
use App\Building\Model\Building;
use App\Building\Model\BuildOrder;
use App\Building\ValueObject\BuildJob;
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
        private BuildQueueService $queue,
        private StockLedger $stock,
        private ConstructionCompletionService $completion,
    ) {
    }

    /** T-365: Das Gebäude, wenn der Ausbau sofort startet, sonst der wartende Auftrag. */
    public function __invoke(PlanetId $planetId, BuildingId $buildingId, ?StorageKind $storageKind = null): Building|BuildOrder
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

        $now = $this->clock->now();
        if ($this->startsAtOnce($planet, $building, $now)) {
            return $this->upgradeAt($planet, $building, $storageKind, $now);
        }

        $type = $building->getType();
        $type->assertStorageKind($storageKind);
        $this->assertUpgradable($planet, $building, $now);
        $cost = $this->costConfig->getCost($type, $this->plannedLevel($planet, $building));

        return $this->queue->enqueue($planet, BuildJob::UPGRADE, $type, $now, $cost->resources, $building, $storageKind);
    }

    /** T-348: Derselbe Ausbau zu einer gegebenen Zeit, siehe `BuildBuildingCommandService::buildAt()`. */
    public function upgradeAt(Planet $planet, Building $building, ?StorageKind $storageKind, DateTimeImmutable $now): Building
    {
        if (!$this->startsAtOnce($planet, $building, $now)) {
            throw new ConstructionBusyException();
        }
        $building->getType()->assertStorageKind($storageKind);

        $this->assertUpgradable($planet, $building, $now);
        $this->debitResources($planet, $this->costConfig->getCost($building->getType(), $building->getLevel()));

        return $this->start($planet, $building, $storageKind, $now);
    }

    /** T-365: Beginnt einen geprüften und bezahlten Ausbau: bindet die Einwohner und legt die Bauzeit fest. */
    public function start(Planet $planet, Building $building, ?StorageKind $storageKind, DateTimeImmutable $now): Building
    {
        $cost = $this->costConfig->getCost($building->getType(), $building->getLevel());
        // Weitere wartende Ausbauten zählen hier nicht: begonnen wird die nächste Stufe.
        $duration = $this->getDurationSeconds($planet, $building, $now, $building->getLevel());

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

    /** T-200: Warum der Ausbau gerade nicht geht, `null` wenn er geht. Ändert nichts. T-365: Ist kein Bau frei, geht es ums Einreihen. */
    public function findBlocker(Planet $planet, Building $building, ?DateTimeImmutable $now = null): ?DomainException
    {
        try {
            $this->assertUpgradable($planet, $building, $now ?? $this->clock->now());
        } catch (DomainException $e) {
            return $e;
        }

        return null;
    }

    /** T-365: Warum ein wartender, schon bezahlter Ausbau noch nicht beginnen kann. */
    public function findStartBlocker(Planet $planet, Building $building, DateTimeImmutable $now): ?DomainException
    {
        $withoutEffect = BuildingWithoutEffectException::find($planet, $building->getType());
        if ($withoutEffect !== null) {
            return $withoutEffect;
        }
        if (!$building->isReady($now)) {
            return new BuildingUnderConstructionException($building->getType(), $building->getId());
        }

        return $this->findWorkerBlocker($planet, $building->getType(), $building->getLevel());
    }

    /** T-365: Stufe, auf die der nächste Ausbau aufsetzt: laufender Bau und wartende Ausbauten zählen schon. */
    public function plannedLevel(Planet $planet, Building $building): int
    {
        return $building->getLevel() + $planet->countWaiting(BuildJob::UPGRADE, $building);
    }

    /** Ein laufendes Gebäude stellt sich auch dann an, wenn ein zweiter Bau frei wäre. */
    private function startsAtOnce(Planet $planet, Building $building, DateTimeImmutable $now): bool
    {
        return $building->isReady($now) && $this->queue->startsAtOnce($planet, $now);
    }

    /**
     * Bauzeit der nächsten Stufe, mit allen Boni, die jetzt gelten.
     *
     * @param int|null $level Stufe vor dem Ausbau, ohne Angabe `plannedLevel()`
     */
    public function getDurationSeconds(Planet $planet, Building $building, DateTimeImmutable $now, ?int $level = null): int
    {
        $rawDuration = $this->durationConfig->getDurationSeconds($building->getType(), $level ?? $this->plannedLevel($planet, $building));
        // T-063: PlanetType × Size Construction-Speed-Bonus
        $speedMulti = $planet->getEffectiveConstructionSpeedMultiplier($building->getType());
        // T-064: Forschungs-Bonus stackt multiplikativ
        $speedMulti *= $this->constructionSpeedResearch->getMultiplier($planet->getPlayer());
        // T-064b → T-172 Rename: Lokales Construction-Yard-Building stackt multiplikativ
        $speedMulti *= $planet->getConstructionYardSpeedMultiplier($now);
        $speedMulti *= $planet->getHqSpeedMultiplier($now);

        return (int) max(1, round($rawDuration / $speedMulti));
    }

    private function assertUpgradable(Planet $planet, Building $building, DateTimeImmutable $now): void
    {
        $type = $building->getType();
        $withoutEffect = BuildingWithoutEffectException::find($planet, $type);
        if ($withoutEffect !== null) {
            throw $withoutEffect;
        }
        $level = $this->plannedLevel($planet, $building);
        if ($type->isMaxLevel($level)) {
            throw new BuildingMaxLevelReachedException($type, $type->getMaxLevel());
        }
        if ($building->isBeingDemolished()) {
            throw new BuildingBeingDemolishedException($building->getType(), $building->getId());
        }
        if ($planet->countWaiting(BuildJob::DEMOLISH, $building) > 0) {
            throw new BuildingOrderWaitingException($type, $building->getId(), BuildJob::DEMOLISH);
        }

        $startsAtOnce = $this->startsAtOnce($planet, $building, $now);
        if (!$startsAtOnce) {
            $this->queue->assertPlaceFree($planet);
        }

        $this->checkResources($planet, $this->costConfig->getCost($type, $level));
        // T-365: Hinter anderen Aufträgen zählen die Einwohner erst beim Start.
        $workerBlocker = $startsAtOnce ? $this->findWorkerBlocker($planet, $type, $level) : null;
        if ($workerBlocker !== null) {
            throw $workerBlocker;
        }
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

    private function findWorkerBlocker(Planet $planet, BuildingType $type, int $level): ?InsufficientPopulationException
    {
        // T-345: sonst bliebe eine verhungerte Kolonie ohne den Versorger, der ihr fehlt.
        if ($type->keepsAlive() && $planet->getPopulation()->isStarved()) {
            return null;
        }

        $needed = $this->costConfig->getCost($type, $level)->populationCost;
        $free = $planet->getPopulation()->getFree();

        return $free < $needed ? new InsufficientPopulationException($needed, $free) : null;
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
