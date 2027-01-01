<?php

declare(strict_types=1);

namespace App\Building\Service;

use App\Building\Exception\BuildingLockedException;
use App\Building\Exception\BuildingAlreadyExistsException;
use App\Building\Exception\BuildingWithoutEffectException;
use App\Building\Exception\ConstructionBusyException;
use App\Building\Exception\IndustrialComplexSiteException;
use App\Building\Exception\InsufficientPopulationException;
use App\Building\Exception\InsufficientResourcesException;
use App\Building\Exception\MineOnIndustrialWorldException;
use App\Building\Exception\PlanetNotFoundException;
use App\Building\Exception\PlanetSlotsFullException;
use App\Building\Exception\SpaceportNotNeededException;
use App\Building\Model\Building;
use App\Building\Model\BuildOrder;
use App\Building\ValueObject\BuildingCost;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Building\ValueObject\BuildJob;
use App\Building\ValueObject\IndustrialComplexRefusal;
use App\Common\Interface\ClockInterface;
use App\Planet\Model\Planet;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Research\Repository\PlayerResearchRepository;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Tick\Service\ConstructionCompletionService;
use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use DomainException;

readonly class BuildBuildingCommandService
{
    public function __construct(
        private EntityManagerInterface $em,
        private PlanetRepository $planetRepository,
        private BuildingCostConfig $costConfig,
        private BuildingDurationConfig $durationConfig,
        private ClockInterface $clock,
        private BuildingUnlockConfig $unlockConfig,
        private PlayerResearchRepository $playerResearchRepository,
        private ConstructionSpeedResearchConfig $constructionSpeedResearch,
        private BuildQueueService $queue,
        private StockLedger $stock,
        private ConstructionCompletionService $completion,
    ) {
    }

    /**
     * T-170: Public Helper für Demo-CLI / UI — checkt ob ein Player ein
     * Building bauen darf (Research-Gate). Wirft KEINE Exception.
     */
    public function isUnlockedFor(Player $player, BuildingType $type): bool
    {
        $req = $this->unlockConfig->requiredResearch($type);
        if ($req === null) {
            return true;
        }
        $level = $this->playerResearchRepository
            ->findOneByPlayerAndSlug($player, $req['slug'])
            ?->getLevel() ?? 0;

        return $level >= $req['level'];
    }

    /** T-365: Der Neubau, wenn er sofort startet, sonst der wartende Auftrag. */
    public function __invoke(PlanetId $planetId, BuildingType $type, ?StorageKind $storageKind = null): Building|BuildOrder
    {
        $planet = $this->planetRepository->find($planetId);
        if ($planet === null) {
            throw new PlanetNotFoundException($planetId);
        }
        $this->completion->complete([$planet]);

        $now = $this->clock->now();
        if ($this->queue->startsAtOnce($planet, $now)) {
            return $this->buildAt($planet, $type, $storageKind, $now);
        }

        $this->checkUnlock($planet, $type);
        $type->assertStorageKind($storageKind);
        $this->assertBuildable($planet, $type, $now);

        return $this->queue->enqueue($planet, BuildJob::BUILD, $type, $now, $this->costConfig->getCost($type)->resources, storageKind: $storageKind);
    }

    /**
     * T-348: Derselbe Bau zu einer gegebenen Zeit, im Welt-Tick steht die Uhr schon am Ende des Sprungs. Fällige Bauten müssen verbucht sein.
     * Reiht nie ein (T-365).
     *
     * @param BuildingId|null $id im Tick eine feste, sonst ergäbe ein langer Sprung andere IDs als viele kurze
     */
    public function buildAt(Planet $planet, BuildingType $type, ?StorageKind $storageKind, DateTimeImmutable $now, ?BuildingId $id = null): Building
    {
        if (!$this->queue->startsAtOnce($planet, $now)) {
            throw new ConstructionBusyException();
        }
        $this->checkUnlock($planet, $type);
        $type->assertStorageKind($storageKind);

        $this->assertBuildable($planet, $type, $now);
        $this->debitResources($planet, $this->costConfig->getCost($type));

        return $this->start($planet, $type, $storageKind, $now, $id);
    }

    /** T-365: Beginnt einen geprüften und bezahlten Neubau: bindet die Einwohner und legt die Bauzeit fest. */
    public function start(Planet $planet, BuildingType $type, ?StorageKind $storageKind, DateTimeImmutable $now, ?BuildingId $id = null): Building
    {
        $cost = $this->costConfig->getCost($type);
        $this->stock->bindPopulation($planet, $cost->populationCost, $type->keepsAlive());

        $duration = $this->getDurationSeconds($planet, $type, $now);

        $building = Building::createNewBuilding($type, $storageKind, $id);
        $building->recordPaidLevel();
        $building->setFinishedAt($now->add(new DateInterval(sprintf('PT%dS', $duration))));
        // T-068: Defense-Buildings starten mit voller HP (Stub für non-Defense).
        $building->restoreFullHp();

        $planet->addBuilding($building, $now);

        // T-096: Lifetime-Counter — zählt Initial-Build pro Player (nicht Upgrades).
        $owner = $planet->getPlayer();
        if ($owner !== null) {
            $owner->recordBuildingBuilt();
        }

        $this->em->flush();

        return $building;
    }

    /**
     * T-200: Warum `$type` hier gerade nicht gebaut werden kann, `null` wenn es geht. Ändert
     * nichts. Die Lagerart beim Depot wählt erst der Bau selbst. T-365: Ist kein Bau frei, geht es ums Einreihen.
     */
    public function findBlocker(Planet $planet, BuildingType $type, ?DateTimeImmutable $now = null): ?DomainException
    {
        try {
            $this->checkUnlock($planet, $type);
            $this->assertBuildable($planet, $type, $now ?? $this->clock->now());
        } catch (DomainException $e) {
            return $e;
        }

        return null;
    }

    /**
     * T-340: Minen und Industriekomplex schließen sich aus, der Komplex braucht dazu eine Kolonie mit fertigem
     * Raumhafen, dessen Abriss auch nicht wartet (T-365). Sonst zählen Gebäude im Bau und im Abriss als vorhanden.
     */
    public function findSiteBlocker(Planet $planet, BuildingType $type, DateTimeImmutable $now): ?DomainException
    {
        if ($type->isMine() && $planet->hasBuildingOfType(BuildingType::INDUSTRIAL_COMPLEX)) {
            return new MineOnIndustrialWorldException($type);
        }
        if ($type !== BuildingType::INDUSTRIAL_COMPLEX) {
            return null;
        }

        $refusal = match (true) {
            $planet->isHomePlanet() => IndustrialComplexRefusal::HOME_PLANET,
            !$planet->hasLastingSpaceport($now) => IndustrialComplexRefusal::NEEDS_SPACEPORT,
            $planet->hasMine() => IndustrialComplexRefusal::HAS_MINES,
            default => null,
        };

        return $refusal === null ? null : new IndustrialComplexSiteException($refusal);
    }

    /** Bauzeit eines Neubaus auf diesem Planeten, mit allen Boni. */
    public function getDurationSeconds(Planet $planet, BuildingType $type, DateTimeImmutable $now): int
    {
        $rawDuration = $this->durationConfig->getDurationSeconds($type, currentLevel: 0);
        // T-063: PlanetType × Size Construction-Speed-Bonus
        $speedMulti = $planet->getEffectiveConstructionSpeedMultiplier($type);
        // T-064: Forschungs-Bonus stackt multiplikativ
        $speedMulti *= $this->constructionSpeedResearch->getMultiplier($planet->getPlayer());
        // T-064b → T-172 Rename: Lokales Construction-Yard-Building stackt multiplikativ
        $speedMulti *= $planet->getConstructionYardSpeedMultiplier($now);
        $speedMulti *= $planet->getHqSpeedMultiplier($now);

        return (int) max(1, round($rawDuration / $speedMulti));
    }

    private function assertBuildable(Planet $planet, BuildingType $type, DateTimeImmutable $now): void
    {
        // T-362: vor allem anderen, sonst riete die Ablehnung zum Ausbau.
        $withoutEffect = BuildingWithoutEffectException::find($planet, $type);
        if ($withoutEffect !== null) {
            throw $withoutEffect;
        }

        if ($type === BuildingType::SPACEPORT && $planet->isHomePlanet()) {
            throw new SpaceportNotNeededException();
        }

        // T-171 Uniqueness-Check
        if ($type->isUnique() && $planet->hasBuildingOfType($type)) {
            throw new BuildingAlreadyExistsException($type);
        }

        $siteBlocker = $this->findSiteBlocker($planet, $type, $now);
        if ($siteBlocker !== null) {
            throw $siteBlocker;
        }

        // T-171 + T-172 Slot-Cap-Check (effektiver Cap inkl. HQ-Bonus)
        $needed = $type->getSlotSize();
        $used = $planet->getBuildingSlotsUsed();
        $cap = $planet->getEffectiveBuildingSlotCap($now);
        if ($used + $needed > $cap) {
            throw new PlanetSlotsFullException($used, $cap, $needed);
        }

        $startsAtOnce = $this->queue->startsAtOnce($planet, $now);
        if (!$startsAtOnce) {
            $this->queue->assertPlaceFree($planet);
        }

        $this->checkResources($planet, $this->costConfig->getCost($type));
        // T-365: Hinter anderen Aufträgen zählen die Einwohner erst beim Start.
        $workerBlocker = $startsAtOnce ? $this->findWorkerBlocker($planet, $type) : null;
        if ($workerBlocker !== null) {
            throw $workerBlocker;
        }
    }

    private function checkUnlock(Planet $planet, BuildingType $type): void
    {
        $req = $this->unlockConfig->requiredResearch($type);
        if ($req === null) {
            return;
        }
        $owner = $planet->getPlayer();
        if ($owner === null) {
            // Foundation: unowned Planet ist Demo/Test-Edge — kein Lock-Check (passiert
            // nur via Direct-Service-Call ohne ClaimStartPlanet-Bootstrap).
            return;
        }
        $level = $this->playerResearchRepository
            ->findOneByPlayerAndSlug($owner, $req['slug'])
            ?->getLevel() ?? 0;
        if ($level < $req['level']) {
            throw new BuildingLockedException($type, $req['slug'], $req['level']);
        }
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

    /** Fehlen für den Neubau freie Einwohner? */
    public function findWorkerBlocker(Planet $planet, BuildingType $type): ?InsufficientPopulationException
    {
        // T-345: sonst bliebe eine verhungerte Kolonie ohne den Versorger, der ihr fehlt.
        if ($type->keepsAlive() && $planet->getPopulation()->isStarved()) {
            return null;
        }

        $needed = $this->costConfig->getCost($type)->populationCost;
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
