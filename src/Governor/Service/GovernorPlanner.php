<?php

declare(strict_types=1);

namespace App\Governor\Service;

use App\Building\Model\Building;
use App\Building\Service\BuildBuildingCommandService;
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
use App\Governor\ValueObject\GovernorWish;
use App\Planet\Model\Planet;
use App\Resource\Service\PopulationConsumptionConfig;
use App\Resource\Service\RenewableProductionConfig;
use App\Resource\Service\ResourceProductionConfig;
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
    ) {
    }

    public function plan(Planet $planet, DateTimeImmutable $now): GovernorPlan
    {
        $blockers = $missing = $kept = [];
        $lookedAhead = false;
        foreach ($this->wishes($planet, $now, $this->whenBuilt($planet, $now)) as $wish) {
            if (!$wish->need->isSurvival() && !$lookedAhead) {
                $kept = self::keep($kept, $this->ironForSuppliers($planet, $this->whenBuilt($planet, $now)));
                $lookedAhead = true;
            }
            $blocker = null;
            foreach ($wish->projects as $project) {
                $found = $this->findBlocker($planet, $wish->need, $project, $kept, $now);
                if ($found === null) {
                    return new GovernorPlan(array_values($blockers), $missing, $wish->need, $project);
                }
                $blocker ??= $found;
            }
            $blockers[self::keyOf($blocker)] ??= $blocker;
            if ($blocker->reason === GovernorBlockerReason::SAVING || $blocker->reason === GovernorBlockerReason::NO_WORKERS) {
                $share = self::shareOf($planet, $blocker->project);
                $needed = array_map(static fn (int $cost): int => $cost * $share, $this->costOf($blocker->project)->resources);
                $kept = self::keep($kept, $needed);
                $missing = self::keep($missing, array_filter(
                    $needed,
                    static fn (int $amount, string $type): bool => $planet->getResourceAmount(ResourceType::from($type)) < $amount,
                    ARRAY_FILTER_USE_BOTH,
                ));
            }
        }

        return new GovernorPlan(array_values($blockers), $missing);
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
            if ($this->findBlocker($planet, GovernorNeed::EXPORT, $project, [], $now) === null) {
                return $project;
            }
        }

        return null;
    }

    /**
     * Alles, was fehlt, das Wichtigste zuerst.
     *
     * @param DateTimeImmutable $then wenn alles Angefangene steht: was der Spieler schon baut, bestellt er nicht noch einmal
     *
     * @return iterable<GovernorWish>
     */
    private function wishes(Planet $planet, DateTimeImmutable $now, DateTimeImmutable $then): iterable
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

        $population = $planet->getPopulation();
        $cap = $planet->computePopulationCap($then);
        if ($population->getTotal() * 20 >= $cap * 19 && $population->getFree() < self::HOUSING_WORKERS) {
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

    /**
     * Ein Hub bringt Strom und Wohnraum, aber auch 100 Einwohner mehr. Reichen die Versorger dafür nicht, kommen sie zuerst: sonst wüchse
     * die Kolonie in den Hunger. Auch ein Hub für mehr Strom zählt deshalb als Wohnraum, nur ein Mangel an Strom geht vor.
     */
    private function growth(Planet $planet, DateTimeImmutable $now, DateTimeImmutable $then): GovernorWish
    {
        $people = $planet->computePopulationCap($then) + self::HUB_CAP;
        foreach ($this->consumption->getSupplies($planet->getType()) as $supply) {
            if ($this->renewables->getOutputPerTick($planet, $supply, $then) < $this->consumption->getDemandPerTick($supply, $planet->getType(), $people)) {
                return new GovernorWish(GovernorNeed::HOUSING, $this->suppliers($planet, $supply, $now, false));
            }
        }

        return new GovernorWish(GovernorNeed::HOUSING, $this->hubs($planet, $now, false));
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
    private function findBlocker(Planet $planet, GovernorNeed $need, GovernorProject $project, array $kept, DateTimeImmutable $now): ?GovernorBlocker
    {
        $cost = $this->costOf($project);
        $reserved = null;
        foreach ($cost->iterateResources() as [$resource, $amount]) {
            $stock = $planet->getResourceAmount($resource);
            $required = $amount * self::shareOf($planet, $project);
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

        $spare = in_array($need, [GovernorNeed::STORAGE, GovernorNeed::MINING, GovernorNeed::EXPORT], true) ? self::SPARE_WORKERS : 0;
        $free = $planet->getPopulation()->getFree();
        // T-345: wie die Spielaktion, eine verhungerte Kolonie baut Strom und Versorger auch ohne freie Einwohner.
        $needsNoWorkers = $spare === 0 && $project->type->keepsAlive() && $planet->getPopulation()->isStarved();
        if (!$needsNoWorkers && $free < $cost->populationCost + $spare) {
            return new GovernorBlocker($need, GovernorBlockerReason::NO_WORKERS, $project, null, $cost->populationCost + $spare, $free);
        }

        $cause = $project->building === null
            ? $this->build->findBlocker($planet, $project->type, $now)
            : $this->upgrade->findBlocker($planet, $project->building, $now);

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
     * Jeder andere Bau, auch ein weiterer Hub, bleibt bei der Hälfte.
     */
    private static function shareOf(Planet $planet, GovernorProject $project): int
    {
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
