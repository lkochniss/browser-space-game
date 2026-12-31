<?php

declare(strict_types=1);

namespace App\Tests\Playthrough;

use App\Building\ValueObject\BuildingType;
use App\Fleet\ValueObject\ColonyFlight;
use App\Planet\Command\SetStorageLimitCommand;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetType;
use App\Research\Service\ResearchDurationConfig;
use App\Research\Service\ResearchQueueService;
use App\Research\Service\ResearchTree;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Command\LoadCargoCommand;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipType;
use App\Stargate\Command\StartStargateStageCommand;
use App\Stargate\Service\StargateService;
use App\Trade\Command\CreateFixedRouteCommand;
use App\Trade\Repository\TradeRouteRepository;
use App\Trade\ValueObject\RouteGood;

/**
 * T-371: Builds the Stargate up to stage 4. One colony at home, then an ocean world for resin and an ice or volcanic world
 * for tritium. Both send their goods home on trade routes, everything is refined on the home planet.
 */
final class StargatePlayer extends HoppingPlayer
{
    private const RESIN = [PlanetType::OCEAN];
    private const TRITIUM = [PlanetType::ICE, PlanetType::VOLCANIC];

    /** A colony ship jumps so many steps at once. */
    private const JUMP = 2;

    /** Fills the hold of a colony ship: 288 of 300 m³. */
    private const MINE_KIT = ['iron_ore' => 90, 'coal' => 60];

    /** The laboratory goes once this level is reached and its slots are needed. */
    private const MINING_RESEARCH = 7;

    /** Each level gives the medium home planet one slot, up to this one. */
    private const MAX_HQ = 7;

    /** Percent of the warehouse, together 100: no product takes the room of another. */
    private const WAREHOUSE = [
        'iron_bar' => 25, 'steel' => 16, 'hull_plate' => 12, 'copper_bar' => 11, 'titanium_bar' => 9,
        'aluminum_bar' => 8, 'composite' => 8, 'shield_module' => 6, 'chip' => 5,
    ];

    /** Each good of the gate with everything it is made of, one after the other. The mines and refineries grow in this order. */
    private const CHAIN = [
        [BuildingType::ALUMINUM_REFINERY, 1], [BuildingType::COMPOSITE_PLANT, 1], [BuildingType::HULL_FOUNDRY, 1],
        [BuildingType::COPPER_REFINERY, 1], [BuildingType::CHIP_FAB, 1], [BuildingType::SHIELD_ASSEMBLER, 1],
        [BuildingType::TITANIUM_REFINERY, 1],
        [BuildingType::COAL_MINE, 3], [BuildingType::IRON_SMELTER, 3], [BuildingType::STEEL_SMELTER, 2],
        [BuildingType::ALUMINUM_REFINERY, 2], [BuildingType::COPPER_REFINERY, 3], [BuildingType::CHIP_FAB, 2],
        [BuildingType::COPPER_MINE, 2], [BuildingType::STEEL_SMELTER, 3], [BuildingType::IRON_SMELTER, 4],
        [BuildingType::COAL_MINE, 4], [BuildingType::STEEL_SMELTER, 4], [BuildingType::COMPOSITE_PLANT, 2],
        [BuildingType::ALUMINUM_REFINERY, 3], [BuildingType::CHIP_FAB, 3], [BuildingType::COPPER_REFINERY, 4],
        [BuildingType::ALUMINUM_REFINERY, 4], [BuildingType::COPPER_MINE, 3], [BuildingType::COPPER_REFINERY, 5],
        [BuildingType::IRON_SMELTER, 5], [BuildingType::COPPER_REFINERY, 6],
    ];

    protected function queuePlaces(): int
    {
        return ResearchQueueService::PLACES;
    }

    protected function keepsSlotsFor(Planet $planet, BuildingType $type): bool
    {
        return true;
    }

    protected function homeSurplus(): int
    {
        return 20;
    }

    protected function bulkWeights(Planet $planet): array
    {
        if (!$planet->isHomePlanet()) {
            return ['iron_ore' => 30, 'coal' => 15]
                + array_fill_keys(array_map(static fn (ResourceType $type): string => $type->value, $this->deposits($planet)), 20);
        }

        return ['uranium_ore' => 3] + parent::bulkWeights($planet)
            + ($this->colonyWith(ResourceType::PLASTIC_RESIN) !== null ? ['plastic_resin' => 10] : [])
            + ($this->colonyWith(ResourceType::TRITIUM_ORE) !== null ? ['tritium_ore' => 6] : []);
    }

    // --- Colonies ---

    protected function wantsToExplore(int $steps): bool
    {
        return true;
    }

    protected function targets(): array
    {
        $underway = $own = [];
        foreach ($this->game->fleets() as $fleet) {
            if ($fleet->getColonyFlight() === ColonyFlight::OUTBOUND && $fleet->getDestination() instanceof Planet) {
                $underway[] = $fleet->getDestination();
            }
        }
        foreach ([...$this->game->planets(), ...$underway] as $planet) {
            $own[] = $planet->getType();
        }
        $best = [];
        foreach ([self::RESIN, self::TRITIUM] as $types) {
            if (array_filter($own, static fn (PlanetType $type): bool => in_array($type, $types, true)) !== []) {
                continue;
            }
            foreach ($this->game->systems() as $steps => $system) {
                $isOpen = $steps === 0 || ($this->game->level('ftl_hyperdrive') > 0 && $this->game->isExplored($system));
                $fitting = !$isOpen ? [] : array_values(array_filter(
                    $this->freePlanets($system, $underway),
                    static fn (Planet $planet): bool => in_array($planet->getType(), $types, true),
                ));
                if ($fitting !== []) {
                    $best[$steps] = $fitting;
                    break;
                }
            }
        }
        ksort($best);
        foreach ($best as $steps => $fitting) {
            return $steps === 0 ? $fitting : $this->withinReach($fitting, $underway);
        }

        // Stage 1 asks for a second planet, any one will do.
        return count($own) === 1 ? $this->freePlanets($this->game->home()->getSolarSystem()) : [];
    }

    protected function colonize(): iterable
    {
        if ($this->colonyWith(ResourceType::PLASTIC_RESIN) === null || $this->colonyWith(ResourceType::TRITIUM_ORE) === null) {
            yield from parent::colonize();
        }
    }

    /** Neither world has coal, and hardly any has iron: the hold takes along what the mine there costs. */
    protected function launch(Ship $ship, Planet $target, array $escorts = []): iterable
    {
        $port = $ship->getPlanet();
        if ($port->isHomePlanet() && $ship->getCargo()->getResources() === [] && in_array($target->getType(), [...self::RESIN, ...self::TRITIUM], true)) {
            foreach (self::MINE_KIT as $resource => $amount) {
                if ($port->getResourceAmount(ResourceType::from($resource)) < $amount) {
                    yield $this->blocked($port, 'Fracht für die Kolonie', ResourceType::from($resource)->getLabel(), self::MINE_KIT, 0);

                    return;
                }
            }
            yield $this->hop($port, 'Laden', new LoadCargoCommand($ship->getId(), self::MINE_KIT));

            return;
        }
        yield from parent::launch($ship, $target, $escorts);
    }

    /**
     * @param non-empty-list<Planet> $wanted
     * @param list<Planet>           $underway
     *
     * @return list<Planet> these, or a stop on the way there
     */
    private function withinReach(array $wanted, array $underway): array
    {
        $goal = $wanted[0]->getSolarSystem();
        $near = false;
        foreach ($this->game->planets() as $planet) {
            $near = $near || $planet->getSolarSystem()->stepsTo($goal) <= self::JUMP;
        }
        if ($near) {
            return $wanted;
        }
        foreach (array_reverse($this->game->systems()) as $system) {
            if ($system->stepsTo($goal) <= self::JUMP && $this->game->home()->getSolarSystem()->stepsTo($system) <= self::JUMP && $this->game->isExplored($system)) {
                foreach ($underway as $planet) {
                    if ($planet->getSolarSystem() === $system) {
                        return [];
                    }
                }
                $free = $this->freePlanets($system);
                if ($free !== []) {
                    return $free;
                }
            }
        }

        return [];
    }

    protected function colonyPlan(Planet $colony): iterable
    {
        if ($colony->getPopulation()->getTotal() === 0) {
            return;
        }
        $mine = match (true) {
            $this->has($colony, ResourceType::PLASTIC_RESIN) => BuildingType::PLASTIC_RESIN_MINE,
            $this->has($colony, ResourceType::TRITIUM_ORE) => BuildingType::TRITIUM_MINE,
            default => null,
        };
        if ($mine === null) {
            yield from parent::colonyPlan($colony);

            return;
        }
        if (($colony->getBulkShares()['coal'] ?? 0) === 0) {
            yield $this->splitBulk($colony, ['coal' => 150]) ?? self::BLOCKED;
        }
        yield $this->build($colony, BuildingType::HUB);
        yield $this->build($colony, BuildingType::WATER_RECLAIMER);
        yield $this->build($colony, BuildingType::AGRI_DOME);
        if (!$colony->getType()->hasBreathableAir()) {
            yield $this->build($colony, BuildingType::ATMOSPHERIC_PROCESSOR);
        }
        if ($this->hasIron($colony)) {
            yield $this->build($colony, BuildingType::IRON_MINE);
        }
        yield $this->build($colony, $mine);
        // A route may stop here for oxygen, even where nobody breathes it.
        yield $this->build($colony, BuildingType::ATMOSPHERIC_PROCESSOR);
        yield from $this->supplies($colony, urgent: false);
        yield $this->build($colony, $mine, 3);
    }

    // --- Home ---

    protected function homePlan(Planet $home): iterable
    {
        if ($home->hasShipyard($this->game->now())) {
            $this->journal->reach('shipyard');
        }
        if ($this->game->level('ftl_hyperdrive') > 0) {
            $this->journal->reach('hyperdrive');
        }
        yield $this->gate($home);
        yield from $this->roomForQueuedResearch($home);
        $this->saveForQueuedResearch($home);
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
        yield $this->build($home, BuildingType::HQ, 2);
        yield $this->research('astronomy');
        yield $this->build($home, BuildingType::SILICON_MINE);
        yield $this->build($home, BuildingType::ALUMINUM_MINE);
        yield $this->build($home, BuildingType::TITANIUM_MINE);
        yield $this->build($home, BuildingType::ATMOSPHERIC_PROCESSOR);
        yield $this->build($home, BuildingType::SHIPYARD);
        yield from $this->supplies($home, urgent: false);
        yield from $this->colonize();
        yield from $this->routes($home);
        yield $this->research('propulsion_hydrogen');
        if (!$this->allDiscovered()) {
            yield $this->build($home, BuildingType::TELESCOPE);
        }
        yield from $this->explore($home);
        yield $this->build($home, BuildingType::RESEARCH_LAB, 2);
        yield $this->research('propulsion_ion');
        yield $this->research('propulsion_fusion');
        yield $this->build($home, BuildingType::URANIUM_MINE);
        yield $this->research('ftl_hyperdrive');
        yield $this->build($home, BuildingType::COAL_MINE, 2);
        yield $this->build($home, BuildingType::IRON_SMELTER, 3);
        yield $this->research('mining_efficiency', 4);
        yield $this->shareWarehouse($home);
        yield $this->build($home, BuildingType::STEEL_SMELTER);
        foreach (self::CHAIN as [$type, $level]) {
            yield $this->build($home, $type, $level);
        }
        yield $this->research('mining_efficiency', self::MINING_RESEARCH);
    }

    protected function obsolete(Planet $planet): array
    {
        return [
            [BuildingType::TELESCOPE, $this->allDiscovered()],
            [BuildingType::PROBE_LAB, $this->unexplored() === []],
            [BuildingType::URANIUM_MINE, $this->game->level('ftl_hyperdrive') > 0],
            [BuildingType::SHIPYARD, $this->isSupplied()],
            [BuildingType::RESEARCH_LAB, $this->isSupplied() && $this->game->level('mining_efficiency') >= self::MINING_RESEARCH],
        ];
    }

    protected function freeSlots(Planet $planet): string
    {
        $canDemolish = array_filter($this->obsolete($planet), fn (array $entry): bool => $entry[1] && $this->buildings($planet, $entry[0]) !== []);

        return $canDemolish === [] && $planet->getHqLevel($this->game->now()) >= self::MAX_HQ ? self::BLOCKED : parent::freeSlots($planet);
    }

    /** Else buildings would use up what a queued research waits for. */
    private function saveForQueuedResearch(Planet $home): void
    {
        foreach ($this->game->service(ResearchQueueService::class)->list($home->getPlayer()) as $entry) {
            $node = $this->game->service(ResearchTree::class)->get($entry->nodeSlug);
            $this->save($home, $this->game->service(ResearchDurationConfig::class)->resourceCost($node, $entry->targetLevel, max(1, $home->getResearchLabLevel($this->game->now())), []));
        }
    }

    /** Begins the next stage as soon as the game allows it. */
    private function gate(Planet $home): string
    {
        $next = $this->game->completedStages() + 1;
        if ($next > 4 || $this->buildings($home, BuildingType::STEEL_SMELTER) === []
            || $this->game->service(StargateService::class)->findBlocker($home->getPlayer(), $next) !== null) {
            return self::DONE;
        }

        return $this->dispatch($home, 'Sternentor Stufe ' . $next, new StartStargateStageCommand($this->game->playerId, $next));
    }

    private function shareWarehouse(Planet $home): string
    {
        foreach (self::WAREHOUSE as $resource => $percent) {
            $type = ResourceType::from($resource);
            if (!$home->hasCustomStorageLimit($type)) {
                return $this->dispatch($home, "Lagergrenze $resource $percent", new SetStorageLimitCommand($this->game->playerId, $home->getId(), $type, $percent));
            }
        }

        return self::DONE;
    }

    // --- Trade routes ---

    /**
     * One medium transport for each of the two worlds. It starts at home, so home pays the supplies for both ways.
     *
     * @return iterable<string>
     */
    private function routes(Planet $home): iterable
    {
        foreach ([ResourceType::PLASTIC_RESIN, ResourceType::TRITIUM_ORE] as $good) {
            $colony = $this->colonyWith($good);
            if ($colony === null || $this->isServed($colony)) {
                continue;
            }
            if (($home->getBulkShares()[$good->value] ?? 0) === 0) {
                yield $this->splitBulk($home, [$good->value => 300]) ?? self::BLOCKED;
            }
            $ship = $this->freeTransport($home);
            if ($ship === null) {
                yield $this->buildShip($home, ShipType::TRANSPORT_MEDIUM);
            } elseif (!$ship->isReady($this->game->now())) {
                yield $this->blocked($home, 'Transporter', 'im Bau', [], 0);
            } else {
                yield $this->hop($home, 'Handelsroute ' . $this->game->systemLabel($colony) . ' ' . $good->value, new CreateFixedRouteCommand(
                    $this->game->playerId,
                    $ship->getId(),
                    $home->getId(),
                    $colony->getId(),
                    [new RouteGood(ResourceType::IRON_ORE, 600, 300), new RouteGood(ResourceType::COAL, 150, 150)],
                    [new RouteGood($good, 100_000, 0)],
                ));
            }
        }
    }

    private function isServed(Planet $colony): bool
    {
        return $this->game->service(TradeRouteRepository::class)->findOpenTouching($colony) !== [];
    }

    private function freeTransport(Planet $home): ?Ship
    {
        foreach ($this->game->ships() as $ship) {
            if ($ship->getType() === ShipType::TRANSPORT_MEDIUM && $ship->getPlanet() === $home && $ship->getFleet() === null) {
                return $ship;
            }
        }

        return null;
    }

    /** Both goods are on their way, no ship is needed any more. */
    private function isSupplied(): bool
    {
        foreach ([ResourceType::PLASTIC_RESIN, ResourceType::TRITIUM_ORE] as $good) {
            $colony = $this->colonyWith($good);
            if ($colony === null || !$this->isServed($colony)) {
                return false;
            }
        }

        return true;
    }

    // --- Helpers ---

    private function colonyWith(ResourceType $good): ?Planet
    {
        foreach ($this->game->planets() as $planet) {
            if ($this->has($planet, $good)) {
                return $planet;
            }
        }

        return null;
    }

    private function has(Planet $planet, ResourceType $good): bool
    {
        return in_array($good, $this->deposits($planet), true);
    }

    /** @return list<ResourceType> */
    private function deposits(Planet $planet): array
    {
        $types = [];
        foreach ($planet->getResourceDeposits() as $deposit) {
            $types[] = $deposit->getResourceType();
        }

        return $types;
    }
}
