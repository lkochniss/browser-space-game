<?php

declare(strict_types=1);

namespace App\Building\Service;

use App\Building\Exception\BuildingBeingDemolishedException;
use App\Building\Exception\BuildingNotDemolishableException;
use App\Building\Exception\BuildingNotFoundException;
use App\Building\Exception\BuildingUnderConstructionException;
use App\Building\Exception\BuildingOrderWaitingException;
use App\Building\Exception\BuildQueueFullException;
use App\Building\Exception\PlanetNotFoundException;
use App\Building\Model\Building;
use App\Building\Model\BuildOrder;
use App\Building\ValueObject\BuildJob;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\ClockInterface;
use App\Planet\Model\Planet;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Tick\Service\ConstructionCompletionService;
use DateInterval;
use DateTimeImmutable;
use DomainException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-261: Startet den Abriss. Er dauert die halbe Bauzeit der aktuellen Stufe und ist ein
 * Auftrag der Bauschlange wie Bau und Ausbau (T-365). Ab dem Start wirkt das Gebäude nicht mehr. Entfernt und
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
        private BuildQueueService $queue,
        private ConstructionCompletionService $completion,
    ) {
    }

    /** T-365: Das Gebäude, wenn der Abriss sofort startet, sonst der wartende Auftrag. */
    public function __invoke(PlanetId $planetId, BuildingId $buildingId): Building|BuildOrder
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
        $blocker = $this->findBlocker($planet, $building);
        if ($blocker !== null) {
            throw $blocker;
        }

        return $this->queue->startsAtOnce($planet, $now)
            ? $this->start($planet, $building, $now)
            : $this->queue->enqueue($planet, BuildJob::DEMOLISH, $building->getType(), $now, building: $building);
    }

    /** T-365: Beginnt einen geprüften Abriss. */
    public function start(Planet $planet, Building $building, DateTimeImmutable $now): Building
    {
        $duration = $this->getDurationSeconds($planet, $building, $now);
        $building->startDemolition($now->add(new DateInterval(sprintf('PT%dS', $duration))));
        $planet->recalculatePopulationCap($now);

        $this->em->flush();

        return $building;
    }

    /** T-336: Warum der Abriss gerade nicht geht, `null` wenn er geht. Ändert nichts; auch die Web-Seite fragt das. */
    public function findBlocker(Planet $planet, Building $building): ?DomainException
    {
        $type = $building->getType();
        $buildingId = $building->getId();
        $now = $this->clock->now();
        if ($building->isBeingDemolished()) {
            return new BuildingBeingDemolishedException($type, $buildingId);
        }
        if (!$building->isReady($now)) {
            return new BuildingUnderConstructionException($type, $buildingId);
        }
        foreach ([BuildJob::DEMOLISH, BuildJob::UPGRADE] as $job) {
            if ($planet->countWaiting($job, $building) > 0) {
                return new BuildingOrderWaitingException($type, $buildingId, $job);
            }
        }
        $keepOne = in_array($type, self::KEEP_ONE, true) && !$this->mayLoseLastIronMine($planet, $type, $now);
        $onlyOneOfItsKind = $keepOne && !$this->hasOtherWorking($planet, $building, $now);
        // T-340: Ohne Raumhafen landen keine Barren, und ein Teil der Rohstoffe ginge verloren.
        $neededByComplex = $type === BuildingType::SPACEPORT && $planet->hasBuildingOfType(BuildingType::INDUSTRIAL_COMPLEX);
        if ($type === BuildingType::HQ || $onlyOneOfItsKind || $neededByComplex) {
            return new BuildingNotDemolishableException($type);
        }

        if (!$this->queue->startsAtOnce($planet, $now)) {
            try {
                $this->queue->assertPlaceFree($planet);
            } catch (BuildQueueFullException $e) {
                return $e;
            }
        }

        return null;
    }

    public function getDurationSeconds(Planet $planet, Building $building, DateTimeImmutable $now): int
    {
        $type = $building->getType();
        $speedMulti = $planet->getEffectiveConstructionSpeedMultiplier($type)
            * $this->constructionSpeedResearch->getMultiplier($planet->getPlayer())
            * $planet->getConstructionYardSpeedMultiplier($now)
            * $planet->getHqSpeedMultiplier($now);
        $buildDuration = $this->durationConfig->getDurationSeconds($type, $building->getLevel() - 1) / $speedMulti;

        return (int) max(1, round($buildDuration / 2));
    }

    /** T-340: Eine Kolonie mit Raumhafen bekommt ihr Eisen per Schiff. Die Heimat bleibt die Quelle, die nie versiegt. */
    private function mayLoseLastIronMine(Planet $planet, BuildingType $type, DateTimeImmutable $now): bool
    {
        return $type === BuildingType::IRON_MINE && !$planet->isHomePlanet() && $planet->hasLastingSpaceport($now);
    }

    /** Ein Gebäude im Neubau oder Abriss zählt nicht: der Neubau ließe sich noch abbrechen. Ein wartender Abriss zählt wie ein laufender (T-365). */
    private function hasOtherWorking(Planet $planet, Building $building, DateTimeImmutable $now): bool
    {
        foreach ($planet->getBuildings() as $other) {
            if ($other !== $building && $other->getType() === $building->getType() && $other->getEffectiveLevel($now) > 0
                && $planet->countWaiting(BuildJob::DEMOLISH, $other) === 0) {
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
