<?php

declare(strict_types=1);

namespace App\Tests\Playthrough;

use App\Building\Command\BuildBuildingCommand;
use App\Building\Command\DemolishBuildingCommand;
use App\Building\Command\UpgradeBuildingCommand;
use App\Building\Exception\InsufficientPopulationException as TooFewWorkers;
use App\Building\Exception\InsufficientResourcesException as TooFewResources;
use App\Building\Exception\PlanetSlotsFullException;
use App\Building\Model\Building;
use App\Building\Service\BuildBuildingCommandService;
use App\Building\Service\BuildingCostConfig;
use App\Building\Service\UpgradeBuildingCommandService;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandInterface;
use App\Fleet\Model\Fleet;
use App\Fleet\ValueObject\ColonyFlight;
use App\Planet\Command\DiscardStockCommand;
use App\Planet\Command\SetBulkSharesCommand;
use App\Planet\Command\SetStorageLimitCommand;
use App\Fleet\Exception\JumpRangeExceededException;
use App\Planet\Model\Planet;
use App\Planet\Service\PlayerPlanetCapCalculator;
use App\Probe\Command\BuildProbeCommand;
use App\Probe\Command\LaunchProbeCommand;
use App\Probe\Exception\InsufficientResourcesException as TooFewProbeResources;
use App\Probe\Service\BuildProbeCommandService;
use App\Probe\Service\ProbeCostConfig;
use App\Probe\ValueObject\ProbeType;
use App\Research\Command\QueueResearchCommand;
use App\Research\Model\Prerequisite\BuildingLevelPrerequisite;
use App\Research\Repository\ActiveResearchRepository;
use App\Research\Service\ResearchDurationConfig;
use App\Research\Service\ResearchQueueService;
use App\Research\Service\ResearchTree;
use App\Research\Service\StartResearchCommandService;
use App\Resource\Service\PopulationConsumptionConfig;
use App\Resource\Service\RenewableProductionConfig;
use App\Resource\Service\ResourceVolumeConfig;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Ship\Command\BuildShipCommand;
use App\Ship\Exception\FlightOutOfRangeException;
use App\Ship\Exception\InsufficientPopulationException as TooFewCrew;
use App\Ship\Exception\InsufficientResourcesException as TooFewShipResources;
use App\Ship\Exception\InsufficientShipSuppliesException;
use App\Ship\Service\BuildShipCommandService;
use App\Ship\Service\ShipCostConfig;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use DomainException;

/**
 * Plays like a careful but not clairvoyant player: works down one plan, saves for the first thing that is
 * blocked and does later things only with what is left over. Reads the same previews console and web show.
 *
 * This is the economy, equal in all scenarios. How colony ships travel is up to `HoppingPlayer`.
 */
abstract class ScriptPlayer
{
    /** The player looks in every tick, for up to 10 minutes: every 2 minutes while there still is something to do. */
    private const LOOKS = 5;
    private const LOOK_SECONDS = 120;
    /** T-381: A look that still finds something to do after so many actions repeats itself. */
    private const MAX_ACTIONS = 80;

    protected const DONE = 'done';
    protected const ACTED = 'acted';
    protected const BLOCKED = 'blocked';

    protected const BULK_WEIGHTS = ['iron_ore' => 30, 'coal' => 20, 'copper_ore' => 10, 'silicon' => 10, 'aluminum_ore' => 10, 'titanium_ore' => 10, 'uranium_ore' => 10];

    /** @var array<string, array<string, int>> planet => resource (or "people") => saved for an earlier step */
    private array $saved = [];
    /** @var array<string, array<string, int>> planet => resource => the most a single earlier step needs */
    private array $needs = [];
    /** @var array<string, true> planets whose bulk store was split against an earlier step in this visit */
    private array $split = [];
    private ?string $firstBlocker = null;
    /** @var array<string, true> refused although the preview had no objection, not again during this visit */
    protected array $failed = [];
    /** A depot is being paid: no second one for its price. */
    private bool $enlargingStore = false;
    /** @var array<string, true> mines and telescope that have done their job on the home planet and are gone */
    protected array $retired = [];

    public function __construct(
        protected readonly Game $game,
        protected readonly Journal $journal,
    ) {
    }

    /** @return string what the first step of the plan waits for until the next visit */
    public function visit(): string
    {
        $this->failed = $this->split = [];
        for ($look = 0; $look < self::LOOKS; ++$look) {
            $actions = 0;
            while ($actions < self::MAX_ACTIONS && $this->act()) {
                ++$actions;
            }
            if ($actions === self::MAX_ACTIONS) {
                throw new \RuntimeException(sprintf('Abbruch in Tick %d: nach %d Aktionen kein Ende, zuletzt "%s".', $this->game->tick(), $actions, $this->journal->lastEvent()));
            }
            if ($actions === 0 || $look === self::LOOKS - 1 || $this->game->secondsToNextTick() <= self::LOOK_SECONDS) {
                break;
            }
            $this->game->advance(self::LOOK_SECONDS);
        }

        return $this->firstBlocker ?? $this->runningJob();
    }

    /** One action, the first possible one of the plan. */
    protected function act(): bool
    {
        $this->saved = $this->needs = [];
        $this->reserve();
        foreach ($this->game->planets() as $planet) {
            foreach ($planet->isHomePlanet() ? [] : $this->colonyPlan($planet) as $result) {
                if ($result === self::ACTED) {
                    return true;
                }
            }
        }
        if ($this->sendHome() === self::ACTED) {
            return true;
        }
        $this->firstBlocker = null;
        foreach ($this->homePlan($this->game->home()) as $result) {
            if ($result === self::ACTED) {
                return true;
            }
        }

        return false;
    }

    // --- Plans ---

    /** @return iterable<string> */
    protected function homePlan(Planet $home): iterable
    {
        if ($home->hasShipyard($this->game->now())) {
            $this->journal->reach('shipyard');
        }
        foreach (['metallurgy' => 'metallurgy', 'advanced_mining' => 'advanced_mining', 'logistics_1' => 'logistics', 'ftl_hyperdrive' => 'hyperdrive'] as $slug => $milestone) {
            if (!$this->journal->has($milestone) && $this->game->level($slug) > 0) {
                $this->journal->reach($milestone);
            }
        }

        yield from $this->roomForQueuedResearch($home);
        yield $this->build($home, BuildingType::RESEARCH_LAB);
        yield $this->build($home, BuildingType::WATER_RECLAIMER);
        yield $this->build($home, BuildingType::AGRI_DOME);
        yield from $this->supplies($home, urgent: true);
        yield $this->research('basic_mining');
        yield $this->build($home, BuildingType::COAL_MINE);
        yield $this->research('metallurgy');
        yield $this->build($home, BuildingType::IRON_SMELTER);
        yield $this->research('mining_efficiency');
        yield $this->build($home, BuildingType::COPPER_MINE);
        yield $this->research('shipbuilding');
        yield $this->build($home, BuildingType::HUB, nth: 1);
        yield $this->build($home, BuildingType::IRON_SMELTER, 2);
        yield $this->research('advanced_mining');
        yield $this->research('mining_efficiency', 2);
        yield $this->build($home, BuildingType::ALUMINUM_MINE);
        yield $this->build($home, BuildingType::TITANIUM_MINE);
        yield $this->build($home, BuildingType::ATMOSPHERIC_PROCESSOR);
        yield $this->build($home, BuildingType::SHIPYARD);
        yield from $this->supplies($home, urgent: false);
        yield from $this->sideGoals($home);

        if ($this->targets() !== [] && $this->planetCap() - $home->getPlayer()->getPlanets()->count() - $this->outbound() <= 0) {
            yield $this->research('logistics_1', $this->game->level('logistics_1') + 1);
        } else {
            yield from $this->colonize();
        }
        yield $this->research('propulsion_hydrogen');
        yield $this->build($home, BuildingType::SILICON_MINE);
        yield $this->build($home, BuildingType::RESEARCH_LAB, 2);
        yield $this->research('propulsion_ion');
        yield $this->research('propulsion_fusion');
        yield $this->build($home, BuildingType::URANIUM_MINE);
        yield $this->research('ftl_hyperdrive');
        yield $this->build($home, BuildingType::HQ, 2);
        yield $this->research('astronomy');
        if (!$this->allDiscovered()) {
            yield $this->build($home, BuildingType::TELESCOPE);
        }
        yield from $this->explore($home);
        yield $this->build($home, BuildingType::IRON_SMELTER, 3);
        yield $this->research('logistics_1');
        yield $this->research('mining_efficiency', 4);
        yield $this->research('logistics_1', 2);
    }

    /** @return iterable<string> steps of a further goal, they go before settling */
    protected function sideGoals(Planet $home): iterable
    {
        return [];
    }

    /** @return iterable<string> */
    protected function colonyPlan(Planet $colony): iterable
    {
        if ($colony->getPopulation()->getTotal() === 0) {
            return;
        }
        yield $this->build($colony, BuildingType::HUB);
        yield $this->build($colony, BuildingType::WATER_RECLAIMER);
        yield $this->build($colony, BuildingType::AGRI_DOME);
        if (!$colony->getType()->hasBreathableAir()) {
            // T-338: the settlers bring the iron for it.
            yield $this->build($colony, BuildingType::ATMOSPHERIC_PROCESSOR);
        }
        if ($this->hasIron($colony)) {
            yield $this->build($colony, BuildingType::IRON_MINE);
        }
        // Without iron the last 100 ore go either into oxygen or into the second pair of suppliers.
        $foreign = $this->game->systemLabel($colony) !== 'S0';
        if ($foreign) {
            yield $this->build($colony, BuildingType::ATMOSPHERIC_PROCESSOR);
        }
        yield from $this->supplies($colony, urgent: false);
        if (!$foreign && $this->hasIron($colony)) {
            yield $this->build($colony, BuildingType::ATMOSPHERIC_PROCESSOR);
        }
    }

    // --- Steps ---

    /**
     * T-363: One probe per wanted system, sent as soon as the telescope has found it.
     *
     * @return iterable<string>
     */
    protected function explore(Planet $home): iterable
    {
        $unexplored = $this->unexplored();
        if ($unexplored === []) {
            return;
        }
        yield $this->build($home, BuildingType::PROBE_LAB);
        if (!$home->hasProbeLab($this->game->now())) {
            return;
        }
        $waiting = $underway = [];
        foreach ($this->game->probes() as $probe) {
            if ($probe->isLaunched()) {
                $underway[] = $probe->getTargetSystem();
            } else {
                $waiting[] = $probe;
            }
        }
        $targets = array_values(array_filter(
            $unexplored,
            fn (SolarSystem $system): bool => $this->game->isDiscovered($system) && !in_array($system, $underway, true),
        ));
        foreach ($waiting as $probe) {
            if ($targets !== [] && $probe->isReady($this->game->now())) {
                yield $this->dispatch($home, 'Sonde nach S' . $home->getSolarSystem()->stepsTo($targets[0]), new LaunchProbeCommand($this->game->playerId, $probe->getId(), $targets[0]->getId()));
            }
        }
        if (count($waiting) < count($targets)) {
            $cost = (new ProbeCostConfig())->getResourceCost(ProbeType::SYSTEM);
            if (!$this->isLeftOver($home, $cost, 0)) {
                yield $this->blocked($home, 'Systemsonde', 'gespart für früheren Schritt', $cost, 0);

                return;
            }
            $blocker = $this->game->service(BuildProbeCommandService::class)->findBlocker($home, ProbeType::SYSTEM);
            yield $blocker !== null
                ? $this->resolve($home, 'Systemsonde', $blocker, $cost, 0)
                : $this->dispatch($home, 'Systemsonde', new BuildProbeCommand($home->getId(), ProbeType::SYSTEM));
        }
    }

    /** @return list<SolarSystem> wanted systems that no probe has reached yet, nearest first */
    protected function unexplored(): array
    {
        return array_values(array_filter(
            $this->game->systems(),
            fn (SolarSystem $system): bool => $this->wantsToExplore($this->game->home()->getSolarSystem()->stepsTo($system)) && !$this->game->isExplored($system),
        ));
    }

    protected function build(Planet $planet, BuildingType $type, int $level = 1, int $nth = 0, ?StorageKind $kind = null): string
    {
        $building = $this->buildings($planet, $type)[$nth] ?? null;
        $current = $building?->getLevel() ?? 0;
        if ($planet->isHomePlanet() && isset($this->retired[$type->value])) {
            return self::DONE;
        }
        if ($building !== null && ($current >= $level || !$building->isReady($this->game->now()))) {
            return self::DONE;
        }
        // T-365: already paid, it starts on its own.
        foreach ($planet->getBuildOrders() as $order) {
            if ($order->getType() === $type && $order->findBuilding() === $building) {
                return self::DONE;
            }
        }
        $step = sprintf('%s %d', $type->getLabel(), $current + 1);
        if (isset($this->failed[$planet->getId() . $step])) {
            return self::BLOCKED;
        }

        if ($type !== BuildingType::HUB) {
            $more = $type->getPowerConsumption($current + 1) - $type->getPowerConsumption($current);
            if ($this->powerLeft($planet) < $more) {
                $hub = $this->moreRoomToLive($planet);
                if ($hub !== self::DONE) {
                    return $hub;
                }
            }
        }

        $cost = (new BuildingCostConfig())->getCost($type, $current);
        $slots = $building === null ? $type->getSlotSize() : 0;
        $saved = $this->saved[(string) $planet->getId()]['slots'] ?? 0;
        $noSlot = $slots > 0 && $saved > 0
            && $planet->getEffectiveBuildingSlotCap($this->game->now()) - $planet->getBuildingSlotsUsed() < $saved + $slots;
        if ($noSlot || !$this->isLeftOver($planet, $cost->resources, $cost->populationCost)) {
            return $this->blocked($planet, $step, 'gespart für früheren Schritt', $cost->resources, 0);
        }
        $blocker = $building === null
            ? $this->game->service(BuildBuildingCommandService::class)->findBlocker($planet, $type)
            : $this->game->service(UpgradeBuildingCommandService::class)->findBlocker($planet, $building);
        if ($blocker !== null) {
            $result = $this->resolve($planet, $step, $blocker, $cost->resources, $cost->populationCost);
            if ($result === self::BLOCKED && $this->keepsSlotsFor($planet, $type)) {
                $this->save($planet, ['slots' => $slots]);
            }

            return $result;
        }

        return $this->dispatch($planet, $step, $building === null
            ? new BuildBuildingCommand($planet->getId(), $type, $kind)
            : new UpgradeBuildingCommand($planet->getId(), $building->getId(), $kind));
    }

    /**
     * A queued research waits for its stock, and no step asks for it any more.
     *
     * @return iterable<string>
     */
    protected function roomForQueuedResearch(Planet $home): iterable
    {
        foreach ($this->game->service(ResearchQueueService::class)->list($home->getPlayer()) as $entry) {
            $node = $this->game->service(ResearchTree::class)->get($entry->nodeSlug);
            $cost = $this->game->service(ResearchDurationConfig::class)->resourceCost($node, $entry->targetLevel, max(1, $home->getResearchLabLevel($this->game->now())), []);
            foreach ($cost as $resource => $amount) {
                $room = $this->makeRoom($home, ResourceType::from($resource), $amount, $cost);
                if ($room !== null) {
                    yield $room;
                }
            }
        }
    }

    protected function research(string $slug, int $level = 1): string
    {
        $home = $this->game->home();
        $player = $home->getPlayer();
        $queue = $this->game->service(ResearchQueueService::class);
        $next = $queue->nextLevel($player, $slug);
        if ($next > $level) {
            return self::DONE;
        }
        $step = sprintf('%s %d', $slug, $next);
        if (isset($this->failed[$home->getId() . $step])) {
            return self::BLOCKED;
        }
        $now = $this->game->now();
        $node = $this->game->service(ResearchTree::class)->get($slug);
        $lab = $home->getResearchLabLevel($now);
        $cost = $this->game->service(ResearchDurationConfig::class)->resourceCost($node, $next, max(1, $lab), []);

        $prepared = $lab >= $node->requiredLabLevel;
        foreach ($node->prerequisites as $prerequisite) {
            if ($prerequisite instanceof BuildingLevelPrerequisite) {
                $prepared = $prepared && ($this->buildings($home, $prerequisite->buildingType)[0] ?? null)?->getEffectiveLevel($now) >= $prerequisite->level;
            } elseif ($queue->nextLevel($player, $prerequisite->slug) <= $prerequisite->level) {
                $prepared = false;
            }
        }
        if (!$prepared) {
            // An earlier step provides it, nothing to save for yet.
            return $this->blocked($home, $step, 'Voraussetzung fehlt', [], 0);
        }
        foreach ($cost as $resource => $amount) {
            $room = $this->makeRoom($home, ResourceType::from($resource), $amount, $cost);
            if ($room !== null) {
                return $room === self::DONE ? $this->blocked($home, $step, 'Lager zu klein', $cost, 0) : $room;
            }
        }
        if (!$this->isLeftOver($home, $cost, 0)) {
            return $this->blocked($home, $step, 'gespart für früheren Schritt', $cost, 0);
        }

        $queued = count($queue->list($player));
        $running = $this->game->service(ActiveResearchRepository::class)->findActiveForPlayer($player) !== null;
        $blocker = $running || $queued > 0
            ? null
            : $this->game->service(StartResearchCommandService::class)->findBlocker($player, $slug, null, [], $now);
        if ($blocker !== null) {
            $this->journal->refused($step, $blocker);

            return $this->blocked($home, $step, $this->missing($home, $blocker, $cost), $cost, 0);
        }
        if ($queued >= $this->queuePlaces()) {
            return $this->blocked($home, $step, 'andere Forschung läuft', $cost, 0);
        }

        return $this->dispatch($home, $step, new QueueResearchCommand($this->game->playerId, $slug));
    }

    /**
     * Water, food and, where people breathe it or home fills colony ships with it, oxygen. Urgent: what lies in store does not last until well after the next visit.
     *
     * @return iterable<string>
     */
    protected function supplies(Planet $planet, bool $urgent): iterable
    {
        $now = $this->game->now();
        $cap = max($planet->getPopulation()->getCap(), $planet->getPopulation()->getTotal());
        // Home fills the colony ships.
        $surplus = $planet->isHomePlanet() ? $this->homeSurplus() : $this->colonySurplus($planet);
        $entries = (new RenewableProductionConfig())->entries();
        if (!$planet->isHomePlanet()) {
            // T-338: The planet type decides what is short, so the weakest supplier comes first.
            $share = fn (array $entry): float => $entry['baseRate'] * $planet->getType()->getSupplyPercent($entry['resource'])
                * array_sum(array_map(static fn (Building $b): int => $b->getLevel(), $this->buildings($planet, $entry['building'])))
                / max(1, (new PopulationConsumptionConfig())->getDemandPerTick($entry['resource'], $planet->getType(), $cap));
            usort($entries, static fn (array $a, array $b): int => $share($a) <=> $share($b));
        }
        foreach ($entries as ['resource' => $resource, 'building' => $type, 'baseRate' => $rate]) {
            // An air breathing colony only fills tanks with it, one processor is enough for that (see `colonyPlan()`).
            $breathes = $planet->getType()->getConsumptionMultiplier($resource) > 0.0;
            if (!$breathes && !$planet->isHomePlanet()) {
                continue;
            }
            $extra = $breathes ? $surplus : intdiv($surplus, 2);
            $demand = (new PopulationConsumptionConfig())->getDemandPerTick($resource, $planet->getType(), $cap);
            $producers = $this->buildings($planet, $type);
            $output = intdiv($rate * $planet->getType()->getSupplyPercent($resource) * array_sum(array_map(static fn (Building $b): int => $b->getLevel(), $producers)), 100);
            if ($urgent) {
                $lacking = $demand - (new RenewableProductionConfig())->getOutputPerTick($planet, $resource, $now);
                $lasts = $lacking <= 0 ? PHP_INT_MAX : intdiv($planet->getResourceAmount($resource), $lacking);
                if ($output >= $demand || $lasts > 25) {
                    continue;
                }
            } elseif ($output >= $demand + $extra) {
                continue;
            }
            $lowest = 0;
            foreach ($producers as $key => $producer) {
                if ($producer->getLevel() < $producers[$lowest]->getLevel()) {
                    $lowest = $key;
                }
            }
            $level = ($producers[$lowest] ?? null)?->getLevel() ?? 0;
            // A second building is cheaper than level 4, but on the crowded home planet it costs a slot.
            $free = $planet->getEffectiveBuildingSlotCap($now) - $planet->getBuildingSlotsUsed();
            $second = count($producers) === 1 && $free > 0 && $level >= ($planet->isHomePlanet() ? 3 : 1);
            yield $second ? $this->build($planet, $type, nth: 1) : $this->build($planet, $type, $level + 1, $lowest);
        }
    }

    /** Whether later steps leave the free slots to this building while it cannot be paid. */
    protected function keepsSlotsFor(Planet $planet, BuildingType $type): bool
    {
        return $type === BuildingType::SHIPYARD;
    }

    /** Supplies per tick the home planet is to produce beyond its own demand. */
    protected function homeSurplus(): int
    {
        return $this->journal->has('home1') ? 40 : 20;
    }

    /** How many researches may wait behind the running one. */
    protected function queuePlaces(): int
    {
        return 1;
    }

    /** @return array<string, int> how the bulk store is shared out among what no step needs */
    protected function bulkWeights(Planet $planet): array
    {
        return self::BULK_WEIGHTS;
    }

    /** @return iterable<string> sends settlers to the next target, in the way of the scenario */
    abstract protected function colonize(): iterable;

    /** Called before everything else: what `colonize()` needs on a colony is not spent there. */
    abstract protected function reserve(): void;

    /** Supplies per tick a colony is to produce beyond its own demand. */
    abstract protected function colonySurplus(Planet $colony): int;

    /** Ships that are done abroad. */
    abstract protected function sendHome(): string;

    /** Whether settlers will ever go to a system so many steps away. */
    abstract protected function wantsToExplore(int $steps): bool;

    /** @return list<Planet> free planets still to be settled, the next one first */
    abstract protected function targets(): array;

    protected function buildShip(Planet $home, ShipType $type): string
    {
        $config = new ShipCostConfig();
        $cost = $config->getResourceCost($type);
        $crew = $config->getPopulationCost($type);
        $step = $type->getLabel();
        if (!$this->isLeftOver($home, $cost, $crew)) {
            return $this->blocked($home, $step, 'gespart für früheren Schritt', $cost, $crew);
        }
        $blocker = $this->game->service(BuildShipCommandService::class)->findBlocker($home, $type);
        if ($blocker !== null) {
            return $this->resolve($home, $step, $blocker, $cost, $crew);
        }

        return $this->dispatch($home, $step, new BuildShipCommand($home->getId(), $type), hop: true);
    }

    // --- Obstacles ---

    /** @param array<string, int> $cost */
    protected function resolve(Planet $planet, string $step, DomainException $blocker, array $cost, int $people): string
    {
        $this->journal->refused($step, $blocker);
        $help = self::DONE;
        if ($blocker instanceof PlanetSlotsFullException) {
            $help = $this->freeSlots($planet);
        } elseif ($blocker instanceof TooFewWorkers || $blocker instanceof TooFewCrew) {
            if ($planet->isHomePlanet() && $planet->getPopulation()->getTotal() >= $planet->getPopulation()->getCap() - 5) {
                $help = $this->moreRoomToLive($planet);
            }
        } elseif ($blocker instanceof TooFewResources || $blocker instanceof TooFewShipResources || $blocker instanceof TooFewProbeResources) {
            foreach ($cost as $resource => $amount) {
                $help = $this->makeRoom($planet, ResourceType::from($resource), $amount, $cost) ?? $help;
                if ($help === self::ACTED) {
                    break;
                }
                if ($planet->isHomePlanet() && $planet->getResourceAmount(ResourceType::from($resource)) < $amount && $this->isBulkFull($planet)) {
                    $help = $this->discardExcess($planet) ?? $this->spendIron($planet);
                    break;
                }
            }
        }

        return $help === self::ACTED ? $help : $this->blocked($planet, $step, $this->missing($planet, $blocker, $cost), $cost, $people);
    }

    /** Full although no single limit is reached: every mine stands still. */
    protected function isBulkFull(Planet $planet): bool
    {
        $used = 0.0;
        foreach ($planet->getResources() as $resource) {
            if ($resource->getType()->getStorageKind() === StorageKind::BULK) {
                $used += $resource->getAmount() * ResourceVolumeConfig::getMultiForResource($resource->getType());
            }
        }

        return $used >= 0.99 * $planet->getStorageVolumeCapacity(StorageKind::BULK, $this->game->now());
    }

    /** The cheapest upgrade of a mine, only to make room for the ore that is missing. */
    private function spendIron(Planet $planet): string
    {
        $cheapest = null;
        $least = PHP_INT_MAX;
        foreach ([BuildingType::COAL_MINE, BuildingType::COPPER_MINE, BuildingType::ALUMINUM_MINE, BuildingType::SILICON_MINE, BuildingType::TITANIUM_MINE] as $type) {
            foreach ($this->buildings($planet, $type) as $mine) {
                $iron = (new BuildingCostConfig())->getCost($type, $mine->getLevel())->resources[ResourceType::IRON_ORE->value] ?? PHP_INT_MAX;
                if ($iron < $least && $this->game->service(UpgradeBuildingCommandService::class)->findBlocker($planet, $mine) === null) {
                    [$cheapest, $least] = [$mine, $iron];
                }
            }
        }
        if ($cheapest === null) {
            return self::BLOCKED;
        }

        return $this->dispatch($planet, sprintf('%s %d (Platz schaffen)', $cheapest->getType()->getLabel(), $cheapest->getLevel() + 1), new UpgradeBuildingCommand($planet->getId(), $cheapest->getId()));
    }

    /** More power and a higher population cap: another hub where there is a slot, else a higher level. */
    protected function moreRoomToLive(Planet $planet): string
    {
        $hubs = $this->buildings($planet, BuildingType::HUB);
        foreach ($hubs as $hub) {
            if (!$hub->isReady($this->game->now())) {
                return self::DONE;
            }
        }
        $free = $planet->getEffectiveBuildingSlotCap($this->game->now()) - $planet->getBuildingSlotsUsed();
        if (count($hubs) < 2 && $free > 0) {
            return $this->build($planet, BuildingType::HUB, nth: count($hubs));
        }
        $lowest = isset($hubs[1]) && $hubs[1]->getLevel() < $hubs[0]->getLevel() ? 1 : 0;

        return $this->build($planet, BuildingType::HUB, ($hubs[$lowest] ?? null)?->getLevel() + 1, $lowest);
    }

    protected function freeSlots(Planet $planet): string
    {
        if (!$planet->isHomePlanet()) {
            return self::BLOCKED;
        }
        foreach ($planet->getBuildings() as $building) {
            if ($building->isBeingDemolished()) {
                return self::BLOCKED;
            }
        }
        foreach ($this->obsolete($planet) as [$type, $isObsolete]) {
            $building = $this->buildings($planet, $type)[0] ?? null;
            if ($isObsolete && $building !== null) {
                $result = $this->dispatch($planet, 'Abriss ' . $type->getLabel(), new DemolishBuildingCommand($planet->getId(), $building->getId()));
                if ($result === self::ACTED) {
                    $this->retired[$type->value] = true;
                }

                return $result;
            }
        }

        return $this->build($planet, BuildingType::HQ, $planet->getHqLevel($this->game->now()) + 1);
    }

    /** @return list<array{BuildingType, bool}> what the home planet can do without, in this order, and whether already now */
    protected function obsolete(Planet $planet): array
    {
        $done = fn (string $slug, int $level = 1): bool => $this->game->level($slug) >= $level;
        $lab = $planet->getResearchLabLevel($this->game->now());

        return [
            [BuildingType::ALUMINUM_MINE, $this->journal->has('shipyard')],
            [BuildingType::TELESCOPE, $this->allDiscovered()],
            [BuildingType::PROBE_LAB, $this->unexplored() === []],
            [BuildingType::SILICON_MINE, $done('propulsion_hydrogen') && $lab >= 2 && $planet->getResourceAmount(ResourceType::SILICON) >= 200],
            [BuildingType::URANIUM_MINE, $done('ftl_hyperdrive') && $planet->getResourceAmount(ResourceType::URANIUM_ORE) >= 40],
            [BuildingType::TITANIUM_MINE, $done('propulsion_fusion') && $planet->getResourceAmount(ResourceType::TITANIUM_ORE) >= 150],
            [BuildingType::COPPER_MINE, $done('logistics_1', 2) && $planet->getResourceAmount(ResourceType::COPPER_ORE) >= 500],
        ];
    }

    /**
     * If a stock can never reach this amount: a higher limit, a new split of the bulk store or a depot. NULL: there is room.
     *
     * @param array<string, int> $cost everything that must lie there at the same time
     */
    protected function makeRoom(Planet $planet, ResourceType $resource, int $amount, array $cost = []): ?string
    {
        $now = $this->game->now();
        $kind = $resource->getStorageKind();
        if ($planet->getStorageLimitQuantity($resource, $now) >= $amount) {
            $id = (string) $planet->getId();
            $this->needs[$id][$resource->value] = max($this->needs[$id][$resource->value] ?? 0, $amount);

            return null;
        }
        if ($kind === StorageKind::BULK) {
            $split = $this->splitBulk($planet, [$resource->value => $amount] + $cost);
            if ($split !== null) {
                return $split;
            }
        } elseif ($planet->getStorageCapacityQuantity($resource, $now) >= $amount) {
            return $this->raiseLimit($planet, $resource, $this->percentFor($planet, $resource, $amount));
        }
        if ($this->enlargingStore) {
            return self::BLOCKED;
        }
        $built = 0;
        foreach ($this->buildings($planet, BuildingType::DEPOT) as $depot) {
            $built += intdiv($depot->getBuiltStorageVolume($kind), BuildingType::DEPOT_VOLUME_PER_LEVEL);
        }

        return $this->depot($planet, $kind, $built + 1);
    }

    private function percentFor(Planet $planet, ResourceType $resource, int $amount): int
    {
        $volume = $amount * ResourceVolumeConfig::getMultiForResource($resource);

        return min(100, (int) ceil($volume * 100 / $planet->getStorageVolumeCapacity($resource->getStorageKind(), $this->game->now())) + 1);
    }

    /**
     * What the cost needs, the rest in proportion to `bulkWeights()`.
     *
     * @param array<string, int> $cost
     *
     * @return array<string, int>|null NULL: it does not fit side by side, or one amount not even alone
     */
    private function sharesFor(Planet $planet, array $cost): ?array
    {
        $needed = [];
        foreach (array_intersect_key($cost, $planet->getBulkShares()) as $value => $amount) {
            $type = ResourceType::from($value);
            // T-381: percentFor() stops at 100, only a depot helps here.
            if ($amount > $planet->getStorageCapacityQuantity($type, $this->game->now())) {
                return null;
            }
            $needed[$value] = $this->percentFor($planet, $type, $amount);
        }
        $left = 100 - array_sum($needed);
        if ($left < 0) {
            return null;
        }
        $others = array_diff_key($this->bulkWeights($planet), $needed);
        $sum = max(1, array_sum($others));
        $shares = $needed + array_map(static fn (int $weight): int => intdiv($weight * $left, $sum), $others);
        $shares[array_key_first($needed)] += 100 - array_sum($shares);

        return $shares;
    }

    /**
     * Keeps the room that earlier steps of the plan save for. If that is too much, the steps take turns, one split per visit.
     *
     * @param array<string, int> $cost
     *
     * @return string|null NULL: it does not fit side by side
     */
    protected function splitBulk(Planet $planet, array $cost): ?string
    {
        $alone = $this->sharesFor($planet, $cost);
        if ($alone === null) {
            return null;
        }
        $id = (string) $planet->getId();
        foreach (array_intersect_key($this->needs[$id] ?? [], $planet->getBulkShares()) as $resource => $amount) {
            $cost[$resource] = max($cost[$resource] ?? 0, $amount);
        }
        $shares = $this->sharesFor($planet, $cost);
        if ($shares === null) {
            if (isset($this->split[$id])) {
                return self::BLOCKED;
            }
            $this->split[$id] = true;
            $shares = $alone;
        }

        return $this->dispatch(
            $planet,
            'Schüttgut ' . http_build_query(array_filter($shares), '', ' '),
            new SetBulkSharesCommand($this->game->playerId, $planet->getId(), $shares),
        );
    }

    /** Throws away what lies above its share. NULL: nothing does. */
    private function discardExcess(Planet $planet): ?string
    {
        foreach ($planet->getBulkShares() as $value => $share) {
            $type = ResourceType::from($value);
            $excess = $planet->getResourceAmount($type) - $planet->getStorageLimitQuantity($type, $this->game->now());
            if ($excess > 0) {
                return $this->dispatch(
                    $planet,
                    sprintf('Abwerfen %d %s', $excess, $value),
                    new DiscardStockCommand($this->game->playerId, $planet->getId(), $type, $excess),
                );
            }
        }

        return null;
    }

    /** Each level enlarges the chosen kind. */
    protected function depot(Planet $planet, StorageKind $kind, int $levels): string
    {
        $depots = $this->buildings($planet, BuildingType::DEPOT);
        $built = array_sum(array_map(static fn (Building $b): int => $b->getBuiltStorageVolume($kind), $depots));
        if (intdiv($built, BuildingType::DEPOT_VOLUME_PER_LEVEL) >= $levels) {
            return self::DONE;
        }

        $this->enlargingStore = true;
        // Prices double per level, so after three levels a second depot is cheaper.
        $free = $planet->getEffectiveBuildingSlotCap($this->game->now()) - $planet->getBuildingSlotsUsed();
        $second = count($depots) === 1 && ($depots[0]->getLevel() >= 4 || ($depots[0]->getLevel() === 3 && $free >= 2));
        $nth = $second ? 1 : max(0, count($depots) - 1);
        $result = $this->build($planet, BuildingType::DEPOT, ($depots[$nth] ?? null)?->getLevel() + 1, $nth, $kind);
        $this->enlargingStore = false;

        return $result;
    }

    protected function raiseLimit(Planet $planet, ResourceType $resource, int $percent): string
    {
        return $this->dispatch(
            $planet,
            sprintf('Lagergrenze %s %d', $resource->value, $percent),
            new SetStorageLimitCommand($this->game->playerId, $planet->getId(), $resource, $percent),
        );
    }

    // --- Helpers ---

    protected function dispatch(Planet $planet, string $step, CommandInterface $command, bool $hop = false): string
    {
        $id = (string) $planet->getId();
        $where = $planet->isHomePlanet() ? 'home' : $this->game->systemLabel($planet);
        $refusal = $this->game->act($command);
        if ($refusal !== null) {
            $this->failed[$id . $step] = true;
            $this->journal->refused($step, $refusal);

            return self::BLOCKED;
        }
        $this->journal->action($hop);
        $this->journal->event($where . ': ' . $step);

        return self::ACTED;
    }

    /** @param array<string, int> $cost */
    protected function blocked(Planet $planet, string $step, string $reason, array $cost, int $people): string
    {
        $this->firstBlocker ??= $step . ': ' . $reason;
        $this->save($planet, $cost + ['people' => $people]);
        $id = (string) $planet->getId();
        foreach ($cost as $resource => $amount) {
            $this->needs[$id][$resource] = max($this->needs[$id][$resource] ?? 0, $amount);
        }

        return self::BLOCKED;
    }

    /** @param array<string, int> $amounts */
    protected function save(Planet $planet, array $amounts): void
    {
        $id = (string) $planet->getId();
        foreach ($amounts as $resource => $amount) {
            $this->saved[$id][$resource] = ($this->saved[$id][$resource] ?? 0) + $amount;
        }
    }

    /** @param array<string, int> $cost */
    protected function isLeftOver(Planet $planet, array $cost, int $people): bool
    {
        $saved = $this->saved[(string) $planet->getId()] ?? [];
        foreach ($cost as $resource => $amount) {
            if (($saved[$resource] ?? 0) > 0 && $planet->getResourceAmount(ResourceType::from($resource)) < $saved[$resource] + $amount) {
                return false;
            }
        }

        return $people === 0 || ($saved['people'] ?? 0) === 0 || $planet->getPopulation()->getFree() >= $saved['people'] + $people;
    }

    /** @param array<string, int> $cost */
    protected function missing(Planet $planet, DomainException $e, array $cost): string
    {
        if ($e instanceof TooFewWorkers || $e instanceof TooFewCrew) {
            return 'Einwohner';
        }
        $short = [];
        foreach ($cost as $resource => $amount) {
            $type = ResourceType::from($resource);
            if ($planet->getResourceAmount($type) < $amount) {
                $short[] = $type->getLabel();
            }
        }

        if ($short !== []) {
            return implode(', ', $short);
        }

        return match (true) {
            $e instanceof FlightOutOfRangeException, $e instanceof JumpRangeExceededException => 'außer Reichweite',
            $e instanceof InsufficientShipSuppliesException => 'zu wenig Vorrat für den Tank',
            $e instanceof PlanetSlotsFullException => 'kein Bauplatz',
            default => (new \ReflectionClass($e))->getShortName(),
        };
    }

    private function runningJob(): string
    {
        foreach ($this->game->fleets() as $fleet) {
            if ($fleet->getColonyFlight() !== null) {
                return $fleet->isWaitingAtStopover() ? 'Kolonieschiff wartet am Stopp' : 'Kolonieflug';
            }
        }

        return 'Bau, Schiffbau oder Forschung läuft';
    }

    /** @return list<Building> */
    protected function buildings(Planet $planet, BuildingType $type): array
    {
        return array_values(array_filter(
            $planet->getBuildings()->toArray(),
            static fn (Building $b): bool => $b->getType() === $type && !$b->isBeingDemolished(),
        ));
    }

    /** With everything that is still being built. */
    protected function powerLeft(Planet $planet): int
    {
        $left = 0;
        foreach ($planet->getBuildings() as $building) {
            $left += $building->getType()->getPowerProduction($building->getEffectiveLevel($this->game->now()) ?: $building->getLevel())
                - $building->getType()->getPowerConsumption($building->getLevel());
        }

        return $left;
    }

    protected function hasIron(Planet $planet): bool
    {
        foreach ($planet->getResourceDeposits() as $deposit) {
            if ($deposit->getResourceType() === ResourceType::IRON_ORE) {
                return true;
            }
        }

        return false;
    }

    protected function planetCap(): int
    {
        return $this->game->service(PlayerPlanetCapCalculator::class)->compute($this->game->player());
    }

    protected function outbound(): int
    {
        return count(array_filter($this->game->fleets(), static fn (Fleet $fleet): bool => $fleet->getColonyFlight() === ColonyFlight::OUTBOUND));
    }

    protected function allDiscovered(): bool
    {
        foreach ($this->game->systems() as $system) {
            if (!$this->game->isDiscovered($system)) {
                return false;
            }
        }

        return true;
    }
}
