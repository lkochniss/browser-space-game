<?php

declare(strict_types=1);

namespace App\Governor\Service;

use App\Building\Model\Building;
use App\Building\Exception\BuildQueueFullException;
use App\Building\Exception\ConstructionBusyException;
use App\Building\Service\BuildBuildingCommandService;
use App\Building\Service\BuildQueueService;
use App\Building\Service\BuildingCostConfig;
use App\Building\Service\ResourceBuildingMap;
use App\Building\Service\UpgradeBuildingCommandService;
use App\Building\ValueObject\BuildingCost;
use App\Building\ValueObject\BuildingType;
use App\GameState\Service\SupplyForecastService;
use App\Governor\ValueObject\GovernorBlocker;
use App\Governor\ValueObject\GovernorBlockerReason;
use App\Governor\ValueObject\GovernorNeed;
use App\Governor\ValueObject\GovernorPlan;
use App\Governor\ValueObject\GovernorProject;
use App\Governor\ValueObject\GovernorTask;
use App\Governor\ValueObject\GovernorTaskSupply;
use App\Governor\ValueObject\GovernorWish;
use App\Planet\Model\Planet;
use App\Resource\Service\PopulationConsumptionConfig;
use App\Resource\Service\RenewableProductionConfig;
use App\Resource\Service\ResourceProductionConfig;
use App\Resource\ValueObject\ResourceCategory;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use DateTimeImmutable;

/**
 * T-348: Was ein Gouverneur auf seiner Kolonie als Nächstes baut. Nur lesend, Welt-Tick und Planetenseite fragen dieselbe Rechnung.
 *
 * Er geht die Nöte in der Reihenfolge von `GovernorNeed` durch und nimmt das erste Vorhaben, das er bezahlen darf. Kann er
 * Wichtigeres noch nicht bezahlen, legt er dafür zurück: sonst hielten viele kleine Minen den teuren Versorger ewig auf.
 */
readonly class GovernorPlanner
{
    /** Er gibt je Bau höchstens 1/COST_SHARE jedes Bestands aus. Ausnahme: `shareOf()`. */
    public const COST_SHARE = 2;

    /** So viele Plätze bleiben für Versorger und Hubs frei, darunter baut er Vorhandenes aus. */
    public const SPARE_SLOTS = 3;

    /** So viele Einwohner bleiben neben Minen und Depots ohne Arbeit, sonst fehlten sie dem nächsten Versorger. */
    public const SPARE_WORKERS = 20;

    /** Ein Hub mehr, wenn die Einwohnergrenze erreicht ist und so wenige frei sind, dass die teuerste Mine nicht mehr ginge. */
    private const HOUSING_WORKERS = self::SPARE_WORKERS + 10;

    /** So viele Depotstufen je Lagerart baut er höchstens, danach soll der Überschuss fort. */
    private const MAX_DEPOT_LEVELS = 3;

    /** T-357: Ab diesem Anteil gilt ein vom Spieler verteiltes Schüttgutlager als voll. */
    private const FULL_PERCENT = 90;
    /**
     * T-349: Liegt von Wasser, Nahrung oder Sauerstoff weniger hier, sollen für die Flüge seiner Aufgabe `TANK_PER_DAY` je Tag übrig sein.
     * Beides mindestens, weite Flüge brauchen mehr (`GovernorTaskPlanner::fuel()`).
     */
    private const TANK_STOCK = 200;
    private const TANK_PER_DAY = 400;

    private const HUB_CAP = 100;
    private const DAY_SECONDS = 86_400;

    public function __construct(
        private BuildBuildingCommandService $build,
        private UpgradeBuildingCommandService $upgrade,
        private BuildingCostConfig $costs,
        private SupplyForecastService $forecast,
        private RenewableProductionConfig $renewables,
        private PopulationConsumptionConfig $consumption,
        private ResourceProductionConfig $production,
        private LocalProduction $local,
        private ResourceBuildingMap $mines,
        private GovernorTaskSupplyService $taskSupply,
        private GovernorTaskPlanner $tasks,
        private BuildQueueService $queue,
    ) {
    }

    /** @param GovernorTask|null $task T-349: seine Aufgabe, solange ihr Ziel dem Spieler gehört */
    public function plan(Planet $planet, DateTimeImmutable $now, ?GovernorTask $task = null): GovernorPlan
    {
        $then = $this->whenBuilt($planet, $now);
        $supply = $this->supplyFor($planet, $task, $now, $then);
        $blockers = $missing = $kept = [];
        $taskBlockers = $supply->blockers ?? [];
        $reserved = null;
        $lookedAhead = false;
        foreach ($this->wishes($planet, $now, $then, $supply) as $wish) {
            if (!$wish->need->isSurvival() && !$lookedAhead) {
                $kept = self::keep($kept, $this->ironForSuppliers($planet, $then));
                $lookedAhead = true;
            }
            if (!$wish->need->isSurvival() && !$wish->forTask) {
                // Was er danach zurücklegt, hält die Lieferung nicht auf.
                $reserved ??= $kept;
            }
            $blocker = null;
            foreach ($wish->projects as $project) {
                $found = $this->findBlocker($planet, $wish, $project, $kept, $now);
                if ($found === null) {
                    return new GovernorPlan(array_values($blockers), $missing, $wish->need, $project, array_values($taskBlockers), $reserved ?? $kept);
                }
                $blocker ??= $found;
            }
            if ($wish->forTask) {
                $taskBlockers[self::keyOf($blocker)] ??= $blocker;
            } else {
                $blockers[self::keyOf($blocker)] ??= $blocker;
            }
            if ($blocker->reason === GovernorBlockerReason::SAVING || $blocker->reason === GovernorBlockerReason::NO_WORKERS) {
                $share = self::shareOf($planet, $blocker->project, $wish->forTask);
                $needed = array_map(static fn (int $cost): int => $cost * $share, $this->costOf($blocker->project)->resources);
                $kept = self::keep($kept, $needed);
                $missing = self::keep($missing, array_filter(
                    $needed,
                    static fn (int $amount, string $type): bool => $planet->getResourceAmount(ResourceType::from($type)) < $amount,
                    ARRAY_FILTER_USE_BOTH,
                ));
            }
        }

        return new GovernorPlan(array_values($blockers), $missing, taskBlockers: array_values($taskBlockers), reserved: $reserved ?? $kept);
    }

    /**
     * T-349: So viel davon lädt die Route seiner Aufgabe nie: Vorrat der Einwohner für einen Tag, das Eisenerz der nächsten Versorger, was
     * er für Überleben und Aufgabe zurücklegt, und wo der Rohstoff nicht nachkommt, je einmal Hub und Eisenmine.
     */
    public function deliveryReserve(Planet $planet, ResourceType $resource, GovernorPlan $plan, DateTimeImmutable $now): int
    {
        $then = $this->whenBuilt($planet, $now);
        $reserve = max($plan->reserved[$resource->value] ?? 0, $this->ironForSuppliers($planet, $then)[$resource->value] ?? 0);
        if (!$this->isMinedHere($planet, $resource)) {
            $reserve += $this->costs->getCost(BuildingType::HUB)->resources[$resource->value] ?? 0;
            $reserve += $resource === ResourceType::IRON_ORE ? $this->costs->getCost(BuildingType::IRON_MINE)->resources[$resource->value] : 0;
        }

        $demand = $this->demandAtCap($planet, $resource, $then);
        $supplies = SupplyForecastService::WARNING_TICKS * $demand;
        // Deckt die Produktion den Verbrauch, genügt ein halbes Lager. Sonst bliebe bei kleinem Lager nie etwas für die Lieferung.
        if ($demand > 0 && $this->renewables->getOutputPerTick($planet, $resource, $now) >= $demand) {
            $supplies = min($supplies, intdiv($planet->getStorageLimitQuantity($resource, $now), 2));
        }

        return $reserve + $supplies;
    }

    /**
     * Schiffe tanken auch Sauerstoff, den eine Kolonie mit Atemluft sonst nie erzeugt. Damit ihre Transporter starten können, bekommt sie
     * einen Versorger dafür.
     *
     * @param list<ResourceType> $supplies was im Tank fehlt
     */
    public function planShipSupplier(Planet $planet, array $supplies, DateTimeImmutable $now): ?GovernorProject
    {
        $then = $this->whenBuilt($planet, $now);
        foreach ($supplies as $supply) {
            if ($this->renewables->getOutputPerTick($planet, $supply, $then) > 0) {
                continue;
            }
            $project = $this->suppliers($planet, $supply, $now, false)[0];
            if ($this->findBlocker($planet, new GovernorWish(GovernorNeed::EXPORT, [$project]), $project, [], $now) === null) {
                return $project;
            }
        }

        return null;
    }

    /**
     * Alles, was fehlt, das Wichtigste zuerst.
     *
     * @param DateTimeImmutable       $then    wenn alles Angefangene steht: was der Spieler schon baut, bestellt er nicht noch einmal
     * @param GovernorTaskSupply|null $forTask was seiner Aufgabe fehlt, NULL ohne eine
     *
     * @return iterable<GovernorWish>
     */
    private function wishes(Planet $planet, DateTimeImmutable $now, DateTimeImmutable $then, ?GovernorTaskSupply $forTask): iterable
    {
        if ($planet->getPopulation()->getTotal() === 0) {
            return;
        }
        if ($planet->getPowerBalance($then) < 0 || $planet->getPowerProduced($then) === 0) {
            yield new GovernorWish(GovernorNeed::POWER, $this->hubs($planet, $now, true));
        }

        $short = [];
        foreach ($this->consumption->getSupplies($planet->getType()) as $supply) {
            $ticks = $this->forecast->ticksLeft($planet, $supply, $then);
            if ($ticks !== null) {
                $short[$supply->value] = $ticks;
            }
        }
        asort($short);
        foreach (array_keys($short) as $supply) {
            yield new GovernorWish(GovernorNeed::SUPPLY, $this->suppliers($planet, ResourceType::from($supply), $now, true));
        }

        foreach ($forTask->lacking ?? [] as $type) {
            yield from $this->taskWishes($planet, $type, $now, $then);
        }

        $population = $planet->getPopulation();
        if (self::isCrowded($planet, $then) && $population->getFree() < self::HOUSING_WORKERS) {
            yield $this->growth($planet, $now, $then);
        }

        foreach ([...$this->depots($planet, $now), ...$this->mines($planet, $now)] as [$need, $projects]) {
            if ($planet->getPowerBalance($then) < $this->powerOf($projects[0])) {
                yield $this->growth($planet, $now, $then);
            } else {
                yield new GovernorWish($need, $projects);
            }
        }
    }

    /** T-349: Was in seinem Amt für die Aufgabe zu bauen ist, NULL ohne eine. */
    private function supplyFor(Planet $planet, ?GovernorTask $task, DateTimeImmutable $now, DateTimeImmutable $then): ?GovernorTaskSupply
    {
        $target = $planet->getPlayer() === null ? null : $task?->targetOf($planet->getPlayer());
        if ($target === null) {
            return null;
        }
        $landing = $target->getCargoLanding($now);
        $fuel = $this->tasks->fuel($planet, $task, $target, $now);
        // Ist die Ware selbst Vorrat der Schiffe, verbrauchen die Flüge sie mit.
        $supply = $this->taskSupply->check(
            $planet,
            $task->resource,
            ($landing->accepts($task->resource) ? $landing->cargoFor($task->perDay) : $task->perDay) + ($task->resource->getCategory() === ResourceCategory::RENEWABLE ? $fuel->perDay : 0),
            $then,
        );

        // Zuerst, was die Schiffe tanken: ohne Sauerstoff startet auch auf Welten mit Atemluft keins.
        $forTank = [];
        foreach ($this->renewables->entries() as $entry) {
            if ($planet->getResourceAmount($entry['resource']) < max(self::TANK_STOCK, $fuel->perTrip)
                && ($this->renewables->getOutputPerTick($planet, $entry['resource'], $then) - $this->demandAtCap($planet, $entry['resource'], $then)) * SupplyForecastService::WARNING_TICKS < max(self::TANK_PER_DAY, $fuel->perDay)) {
                $forTank[$entry['building']->value] = $entry['building'];
            }
        }

        return new GovernorTaskSupply([...array_values($forTank), ...array_filter($supply->lacking, static fn (BuildingType $type): bool => !isset($forTank[$type->value]))], $supply->blockers);
    }

    /**
     * T-349: Eine Anlage für die Aufgabe, davor die Minen für ihr Baumaterial, sonst nähme die Route ihm den Rohstoff immer wieder weg.
     * Steht hier Eisenerz an, kommt dessen Mine immer zuerst: er darf alles ausgeben und käme ohne sie nie wieder an welches.
     *
     * @return iterable<GovernorWish>
     */
    private function taskWishes(Planet $planet, BuildingType $type, DateTimeImmutable $now, DateTimeImmutable $then): iterable
    {
        $projects = $this->newOrUpgrade($planet, $type, $now, self::SPARE_SLOTS, false);
        foreach ([...array_map(static fn (GovernorProject $mine): array => [$mine], $this->minesBefore($planet, $projects[0], $now)), $projects] as $next) {
            if ($planet->getPowerBalance($then) < $this->powerOf($next[0])) {
                yield $this->growth($planet, $now, $then, true);

                continue;
            }
            if (self::isCrowded($planet, $then) && $planet->getPopulation()->getFree() < $this->costOf($next[0])->populationCost + self::SPARE_WORKERS) {
                yield $this->growth($planet, $now, $then, true);
            }
            yield new GovernorWish(GovernorNeed::TASK, $next, true);
        }
    }

    /** @return list<GovernorProject> */
    private function minesBefore(Planet $planet, GovernorProject $project, DateTimeImmutable $now): array
    {
        $before = [];
        foreach ($this->costOf($project)->iterateResources() as [$resource, $amount]) {
            if ($this->mines->canProduce($project->type, $resource) || $this->isMinedHere($planet, $resource)
                || ($resource !== ResourceType::IRON_ORE && $planet->getResourceAmount($resource) >= $amount)) {
                continue;
            }
            foreach ($planet->getResourceDeposits() as $deposit) {
                foreach ($deposit->getResourceType() === $resource && $deposit->getAmount() > 0 ? $this->mines->getBuildingsForResource($resource) : [] as $value) {
                    $mine = new GovernorProject(BuildingType::from($value));
                    if ($this->build->findSiteBlocker($planet, $mine->type, $now) === null) {
                        array_push($before, ...$this->minesBefore($planet, $mine, $now), ...[$mine]);
                    }
                }
            }
        }

        return $before;
    }

    /**
     * Ein Hub bringt Strom und Wohnraum, aber auch 100 Einwohner mehr. Reichen die Versorger dafür nicht, kommen sie zuerst: sonst wüchse
     * die Kolonie in den Hunger. Auch ein Hub für mehr Strom zählt deshalb als Wohnraum, nur ein Mangel an Strom geht vor.
     */
    private function growth(Planet $planet, DateTimeImmutable $now, DateTimeImmutable $then, bool $forTask = false): GovernorWish
    {
        $people = $planet->computePopulationCap($then) + self::HUB_CAP;
        foreach ($this->consumption->getSupplies($planet->getType()) as $supply) {
            if ($this->renewables->getOutputPerTick($planet, $supply, $then) < $this->consumption->getDemandPerTick($supply, $planet->getType(), $people)) {
                return new GovernorWish(GovernorNeed::HOUSING, $this->suppliers($planet, $supply, $now, false), $forTask);
            }
        }

        return new GovernorWish(GovernorNeed::HOUSING, $this->hubs($planet, $now, false), $forTask);
    }

    /** @return non-empty-list<GovernorProject> */
    private function hubs(Planet $planet, DateTimeImmutable $now, bool $forSurvival): array
    {
        return $this->newOrUpgrade($planet, BuildingType::HUB, $now, $forSurvival ? 0 : self::SPARE_SLOTS, $forSurvival);
    }

    /** @return non-empty-list<GovernorProject> */
    private function suppliers(Planet $planet, ResourceType $supply, DateTimeImmutable $now, bool $forSurvival): array
    {
        foreach ($this->renewables->entries() as $entry) {
            if ($entry['resource'] === $supply) {
                return $this->newOrUpgrade($planet, $entry['building'], $now, self::SPARE_SLOTS, $forSurvival);
            }
        }

        throw new \LogicException(sprintf('Nothing produces %s', $supply->value));
    }

    /**
     * Neubau, solange danach noch $spare Plätze frei sind, sonst der Ausbau der niedrigsten Stufe. Zum Überleben nimmt er notfalls
     * auch die letzten Plätze, wenn der Ausbau zu teuer ist.
     *
     * @return non-empty-list<GovernorProject>
     */
    private function newOrUpgrade(Planet $planet, BuildingType $type, DateTimeImmutable $now, int $spare, bool $forSurvival): array
    {
        $new = new GovernorProject($type);
        $lowest = $this->lowest($planet, $type, $now);
        if ($lowest === null || self::freeSlots($planet, $now) - $type->getSlotSize() >= $spare) {
            return $lowest === null ? [$new] : [$new, new GovernorProject($type, $lowest)];
        }

        return $forSurvival ? [new GovernorProject($type, $lowest), $new] : [new GovernorProject($type, $lowest)];
    }

    /** @return list<array{GovernorNeed, non-empty-list<GovernorProject>}> */
    private function depots(Planet $planet, DateTimeImmutable $now): array
    {
        $full = [];
        foreach ($this->local->of($planet, $now) as $resource) {
            $kind = $resource->getStorageKind();
            if ($planet->maxProducibleQuantity($resource, 1, $now) === 0 && !self::isIntended($planet, $resource, $now)) {
                $full[$kind->value] = $kind;
            }
        }

        $wishes = [];
        foreach (StorageKind::cases() as $kind) {
            if (!isset($full[$kind->value]) || self::depotLevels($planet, $kind) >= self::MAX_DEPOT_LEVELS) {
                continue;
            }
            if (self::freeSlots($planet, $now) - BuildingType::DEPOT->getSlotSize() >= self::SPARE_SLOTS) {
                $wishes[] = [GovernorNeed::STORAGE, [new GovernorProject(BuildingType::DEPOT, storageKind: $kind)]];
            } elseif (($lowest = $this->lowest($planet, BuildingType::DEPOT, $now)) !== null) {
                $wishes[] = [GovernorNeed::STORAGE, [new GovernorProject(BuildingType::DEPOT, $lowest, $kind)]];
            }
        }

        return $wishes;
    }

    /**
     * Eine Grenze des Spielers ist Absicht, kein Platzmangel. T-357: Ein Anteil von 0 % ebenso. Hat der Spieler das Schüttgutlager
     * verteilt, fehlt erst Platz, wenn es fast voll ist: sonst baute der Gouverneur dort nie wieder ein Depot.
     */
    private static function isIntended(Planet $planet, ResourceType $resource, DateTimeImmutable $now): bool
    {
        $kind = $resource->getStorageKind();
        if ($kind !== StorageKind::BULK) {
            return $planet->hasCustomStorageLimit($resource);
        }

        return $planet->getStorageLimitPercent($resource) === 0
            || ($planet->hasCustomStorageLimit($resource)
                && $planet->getStorageVolumeUsed($kind) * 100 < $planet->getStorageVolumeCapacity($kind, $now) * self::FULL_PERCENT);
    }

    /**
     * Eine Mine je Vorkommen, dann Ausbau, solange der Bestand unter der halben Grenze liegt. Eisenerz zuerst, daraus ist alles gebaut.
     *
     * @return list<array{GovernorNeed, non-empty-list<GovernorProject>}>
     */
    private function mines(Planet $planet, DateTimeImmutable $now): array
    {
        $deposits = [];
        foreach ($planet->getResourceDeposits() as $deposit) {
            $deposits[$deposit->getResourceType()->value] = $deposit->getAmount();
        }

        $new = $more = [];
        // Die Reihenfolge der Rohstoffe, nicht die der Vorkommen: Eisenerz steht vorn.
        foreach (ResourceType::cases() as $resource) {
            $left = $deposits[$resource->value] ?? 0;
            if ($left === 0) {
                continue;
            }
            $limit = $planet->getStorageLimitQuantity($resource, $now);
            $stock = $planet->getResourceAmount($resource);
            foreach ($stock < $limit ? $this->mines->getBuildingsForResource($resource) : [] as $value) {
                $type = BuildingType::from($value);
                $perLevel = $this->production->getBaseProduction($resource) * $planet->getEffectiveMiningMultiplier($resource, $now);
                $levels = self::levels($planet, $type);
                if ($perLevel <= 0.0 || $left < $perLevel * ($levels + 1) * SupplyForecastService::WARNING_TICKS
                    || $this->build->findSiteBlocker($planet, $type, $now) !== null) {
                    continue;
                }
                $lowest = $this->lowest($planet, $type, $now);
                if ($levels === 0 && self::freeSlots($planet, $now) - $type->getSlotSize() >= self::SPARE_SLOTS) {
                    $new[] = [GovernorNeed::MINING, [new GovernorProject($type)]];
                } elseif ($lowest !== null && $stock * 2 < $limit) {
                    $more[] = [GovernorNeed::MINING, [new GovernorProject($type, $lowest)]];
                }
            }
        }

        return [...$new, ...$more];
    }

    /** @param array<string, int> $kept ResourceType-Wert => Bestand, der für Wichtigeres bleibt */
    private function findBlocker(Planet $planet, GovernorWish $wish, GovernorProject $project, array $kept, DateTimeImmutable $now): ?GovernorBlocker
    {
        $need = $wish->need;
        $cost = $this->costOf($project);
        $reserved = null;
        foreach ($cost->iterateResources() as [$resource, $amount]) {
            $stock = $planet->getResourceAmount($resource);
            $required = $amount * self::shareOf($planet, $project, $wish->forTask);
            if ($stock < $required) {
                $room = $this->isMinedHere($planet, $resource)
                    ? $planet->getStorageLimitQuantity($resource, $now)
                    : $planet->getDeliverableQuantity($resource, $now);

                return $room < $required
                    ? new GovernorBlocker($need, GovernorBlockerReason::STORAGE_TOO_SMALL, $project, $resource, $required, $room)
                    : new GovernorBlocker($need, GovernorBlockerReason::SAVING, $project, $resource, $required, $stock);
            }
            // Die Mine für genau diesen Rohstoff bringt ihn schneller herein, als Sparen es täte.
            $keep = $this->mines->canProduce($project->type, $resource) ? 0 : $kept[$resource->value] ?? 0;
            if ($stock - $amount < $keep) {
                $reserved ??= new GovernorBlocker($need, GovernorBlockerReason::RESERVED, $project, $resource, $keep + $amount, $stock);
            }
        }
        if ($reserved !== null) {
            return $reserved;
        }

        $spare = in_array($need, [GovernorNeed::TASK, GovernorNeed::STORAGE, GovernorNeed::MINING, GovernorNeed::EXPORT], true) ? self::SPARE_WORKERS : 0;
        $free = $planet->getPopulation()->getFree();
        // T-345: wie die Spielaktion, eine verhungerte Kolonie baut Strom und Versorger auch ohne freie Einwohner.
        $needsNoWorkers = $spare === 0 && $project->type->keepsAlive() && $planet->getPopulation()->isStarved();
        if (!$needsNoWorkers && $free < $cost->populationCost + $spare) {
            return new GovernorBlocker($need, GovernorBlockerReason::NO_WORKERS, $project, null, $cost->populationCost + $spare, $free);
        }

        $cause = $project->building === null
            ? $this->build->findBlocker($planet, $project->type, $now)
            : $this->upgrade->findBlocker($planet, $project->building, $now);
        // T-365: Er reiht nie ein.
        if (($cause === null || $cause instanceof BuildQueueFullException) && !$this->queue->startsAtOnce($planet, $now)) {
            $cause = new ConstructionBusyException();
        }

        return $cause === null ? null : new GovernorBlocker($need, GovernorBlockerReason::REFUSED, $project, cause: $cause);
    }

    /**
     * Wo nichts Eisenerz fördert, ist es endlich. Dann bleibt so viel liegen, wie die Versorger für alle Einwohner noch kosten.
     *
     * @return array<string, int>
     */
    private function ironForSuppliers(Planet $planet, DateTimeImmutable $then): array
    {
        if ($this->isMinedHere($planet, ResourceType::IRON_ORE)) {
            return [];
        }
        $iron = 0;
        foreach ($this->renewables->entries() as $entry) {
            $demand = $this->consumption->getDemandPerTick($entry['resource'], $planet->getType(), $planet->computePopulationCap($then));
            $missing = $demand - $this->renewables->getOutputPerTick($planet, $entry['resource'], $then);
            $perLevel = $entry['baseRate'] * $planet->getType()->getSupplyPercent($entry['resource']) / 100;
            $cost = $this->costs->getCost($entry['building'])->resources[ResourceType::IRON_ORE->value] ?? 0;
            $iron += $missing > 0 ? (int) ceil($missing / $perLevel) * $cost : 0;
        }

        return $iron === 0 ? [] : [ResourceType::IRON_ORE->value => $iron];
    }

    private function isMinedHere(Planet $planet, ResourceType $resource): bool
    {
        foreach ($planet->getBuildings() as $building) {
            if (!$building->isBeingDemolished() && $this->mines->canProduce($building->getType(), $resource)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Der erste Hub darf den ganzen Bestand kosten: Ohne Strom überlebt keine Kolonie, und eine Gründung bringt genau seine Kosten mit.
     * T-349: Für seine Aufgabe gilt nur, was für Wichtigeres liegen bleibt. Jeder andere Bau, auch ein weiterer Hub, bleibt bei der Hälfte.
     */
    private static function shareOf(Planet $planet, GovernorProject $project, bool $forTask): int
    {
        if ($forTask) {
            return 1;
        }
        if ($project->type->getPowerProduction(1) === 0) {
            return self::COST_SHARE;
        }
        foreach ($planet->getBuildings() as $building) {
            if ($building->getType()->getPowerProduction(1) > 0) {
                return self::COST_SHARE;
            }
        }

        return 1;
    }

    /** Höchstens 5 % unter der Einwohnergrenze: ohne Hub kommen keine freien Leute mehr dazu. */
    private static function isCrowded(Planet $planet, DateTimeImmutable $then): bool
    {
        return $planet->getPopulation()->getTotal() * 20 >= $planet->computePopulationCap($then) * 19;
    }

    private function demandAtCap(Planet $planet, ResourceType $resource, DateTimeImmutable $then): int
    {
        return $this->consumption->getDemandPerTick($resource, $planet->getType(), $planet->computePopulationCap($then));
    }

    private function costOf(GovernorProject $project): BuildingCost
    {
        return $this->costs->getCost($project->type, $project->building?->getLevel() ?? 0);
    }

    /** Wie viel Strom das Vorhaben zusätzlich zieht. */
    private function powerOf(GovernorProject $project): int
    {
        return $project->type->getPowerConsumption($project->level()) - $project->type->getPowerConsumption($project->level() - 1);
    }

    /** Das Gebäude mit der niedrigsten Stufe, das sich jetzt ausbauen lässt. */
    private function lowest(Planet $planet, BuildingType $type, DateTimeImmutable $now): ?Building
    {
        $lowest = null;
        foreach ($planet->getBuildings() as $building) {
            if ($building->getType() !== $type || !$building->isReady($now) || $building->isBeingDemolished()) {
                continue;
            }
            if ($lowest === null || [$building->getLevel(), (string) $building->getId()] < [$lowest->getLevel(), (string) $lowest->getId()]) {
                $lowest = $building;
            }
        }

        return $lowest;
    }

    /** Alle Stufen dieses Typs, auch die im Bau. */
    private static function levels(Planet $planet, BuildingType $type): int
    {
        $levels = 0;
        foreach ($planet->getBuildings() as $building) {
            $levels += $building->getType() === $type ? $building->getLevel() : 0;
        }

        return $levels;
    }

    private static function depotLevels(Planet $planet, StorageKind $kind): int
    {
        $levels = 0;
        foreach ($planet->getBuildings() as $building) {
            $levels += $building->getType() === BuildingType::DEPOT ? count(array_keys($building->getStorageKinds(), $kind, true)) : 0;
        }

        return $levels;
    }

    private static function freeSlots(Planet $planet, DateTimeImmutable $now): int
    {
        return $planet->getEffectiveBuildingSlotCap($now) - $planet->getBuildingSlotsUsed();
    }

    /** Wenn alles Angefangene steht, höchstens einen Spieltag voraus: was später fertig wird, hilft jetzt nicht. */
    private function whenBuilt(Planet $planet, DateTimeImmutable $now): DateTimeImmutable
    {
        $horizon = $now->modify(sprintf('+%d seconds', self::DAY_SECONDS));
        $then = $now;
        foreach ($planet->getBuildings() as $building) {
            $finishedAt = $building->getFinishedAt();
            if ($finishedAt > $then) {
                $then = min($finishedAt, $horizon);
            }
        }

        return $then;
    }

    /**
     * @param array<string, int> $kept
     * @param array<string, int> $amounts
     *
     * @return array<string, int> je Rohstoff das Größere
     */
    private static function keep(array $kept, array $amounts): array
    {
        foreach ($amounts as $type => $amount) {
            $kept[$type] = max($kept[$type] ?? 0, $amount);
        }

        return $kept;
    }

    /** Dieselbe Not nicht zweimal melden: vor jeder Mine kann derselbe Hub fehlen. */
    private static function keyOf(GovernorBlocker $blocker): string
    {
        return $blocker->need->value . ':' . $blocker->project?->type->value . ':' . $blocker->project?->storageKind?->value;
    }
}
