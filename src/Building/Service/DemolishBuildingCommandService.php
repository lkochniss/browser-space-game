<?php

declare(strict_types=1);

namespace App\Building\Service;

use App\Building\Exception\BuildingBeingDemolishedException;
use App\Building\Exception\BuildingNotDemolishableException;
use App\Building\Exception\BuildingNotFoundException;
use App\Building\Exception\BuildingUnderConstructionException;
use App\Building\Exception\BuildQueueFullException;
use App\Building\Exception\PlanetNotFoundException;
use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\ClockInterface;
use App\Planet\Model\Planet;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Tick\Service\ConstructionCompletionService;
use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-261: Startet den Abriss. Er dauert die halbe Bauzeit der aktuellen Stufe und belegt
 * einen Platz in der Bauschlange; das Gebäude wirkt sofort nicht mehr. Entfernt und
 * erstattet wird erst am Ende (`ConstructionCompletionProcessor`).
 */
readonly class DemolishBuildingCommandService
{
    /** Ohne Strom oder Eisen kommt ein Planet nicht mehr voran: je einer bleibt stehen. */
    private const KEEP_ONE = [BuildingType::HUB, BuildingType::IRON_MINE];

    public function __construct(
        private EntityManagerInterface $em,
        private PlanetRepository $planetRepository,
        private BuildingDurationConfig $durationConfig,
        private ClockInterface $clock,
        private ConstructionSpeedResearchConfig $constructionSpeedResearch,
        private BuildQueueCapCalculator $queueCapCalculator,
        private ConstructionCompletionService $completion,
    ) {
    }

    public function __invoke(PlanetId $planetId, BuildingId $buildingId): Building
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

        $type = $building->getType();
        $now = $this->clock->now();
        if ($building->isBeingDemolished()) {
            throw new BuildingBeingDemolishedException($type, $buildingId);
        }
        if (!$building->isReady($now)) {
            throw new BuildingUnderConstructionException($type, $buildingId);
        }
        $onlyOneOfItsKind = in_array($type, self::KEEP_ONE, true) && !$this->hasOtherWorking($planet, $building, $now);
        if ($type === BuildingType::HQ || $onlyOneOfItsKind) {
            throw new BuildingNotDemolishableException($type);
        }

        $active = $planet->countActiveBuildJobs($now);
        $queueCap = $this->queueCapCalculator->compute($planet, $planet->getPlayer(), $now);
        if ($active >= $queueCap) {
            throw new BuildQueueFullException($active, $queueCap);
        }

        $speedMulti = $planet->getEffectiveConstructionSpeedMultiplier($type)
            * $this->constructionSpeedResearch->getMultiplier($planet->getPlayer())
            * $planet->getConstructionYardSpeedMultiplier($now);
        $buildDuration = $this->durationConfig->getDurationSeconds($type, $building->getLevel() - 1) / $speedMulti;
        $duration = (int) max(1, round($buildDuration / 2));

        $building->startDemolition($now->add(new DateInterval(sprintf('PT%dS', $duration))));
        $planet->recalculatePopulationCap($now);

        $this->em->flush();

        return $building;
    }

    /** Ein Gebäude im Neubau oder Abriss zählt nicht: der Neubau ließe sich noch abbrechen. */
    private function hasOtherWorking(Planet $planet, Building $building, DateTimeImmutable $now): bool
    {
        foreach ($planet->getBuildings() as $other) {
            if ($other !== $building && $other->getType() === $building->getType() && $other->getEffectiveLevel($now) > 0) {
                return true;
            }
        }

        return false;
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
}
