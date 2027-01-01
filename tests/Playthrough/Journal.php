<?php

declare(strict_types=1);

namespace App\Tests\Playthrough;

use App\GameState\Service\RefusalText;
use App\Planet\Model\Planet;
use App\Resource\Service\PopulationConsumptionConfig;
use App\Resource\Service\RenewableProductionConfig;
use App\Resource\ValueObject\ResourceType;
use App\Trade\Model\TradeRoute;
use App\Trade\Repository\TradeRouteRepository;
use App\Trade\Service\TradeRouteProcessor;
use App\Trade\ValueObject\RouteGood;
use DomainException;

/** What happened in one game: milestones, flights, actions, waiting, refusals, shortages. Only reads the game. */
final class Journal
{
    /** In this order the goals of a hopping game are pursued. "Sn" is the system n steps from home. */
    private const HOPPING = ['shipyard', 'home1', 'home2', 'home3', 'hyperdrive', 'S1', 'S3', 'S4'];

    /** T-371: "resin" and "tritium" are the first colonies with such a deposit. */
    private const STARGATE = ['shipyard', 'home1', 'hyperdrive', 'resin', 'tritium', 'stage1', 'stage2', 'stage3', 'stage4'];

    /** The scenarios differ from here on, so supplies, actions and flights count from here. */
    private const START = 'S1';

    /** @var array<string, int> */
    private array $milestones = [];
    /** @var array<string, array<string, int>> goal => what was missing => ticks */
    private array $waits = [];
    /** @var array<string, array{count: int, first: int, text: string}> */
    private array $refusals = [];
    /** @var array<string, array{goal: string, type: string, size: string, founded: int, shortage: ?int}> planet ID => colony */
    private array $colonies = [];
    /** @var list<string> */
    private array $events = [];
    /** @var list<array{goal: ?string, way: string, launch: int, ticks: int, supplies: int}> */
    private array $flights = [];
    /** @var array{all: int, hopping: int} */
    private array $actions = ['all' => 0, 'hopping' => 0];
    /** @var array<string, string> goal => remark */
    private array $notes = [];
    /** @var array<string, array{tick: int, ways: array<string, array<string, int>>}> goal => what was in reach at the launch */
    private array $reach = [];

    /** @var list<string> */
    private readonly array $goals;

    public function __construct(private readonly Game $game, Scenario $scenario)
    {
        $this->goals = match (true) {
            $scenario === Scenario::STARGATE => self::STARGATE,
            $scenario->fightsPirates() => [...self::HOPPING, 'battle'],
            default => self::HOPPING,
        };
    }

    public function reach(string $milestone): void
    {
        if (!isset($this->milestones[$milestone])) {
            $this->milestones[$milestone] = $this->game->tick();
            $this->event('reached ' . $milestone);
        }
    }

    public function has(string $milestone): bool
    {
        return isset($this->milestones[$milestone]);
    }

    /** NULL: all goals reached. */
    public function phase(): ?string
    {
        foreach ($this->goals as $goal) {
            if (!$this->has($goal)) {
                return $goal;
            }
        }

        return null;
    }

    public function event(string $text): void
    {
        $this->events[] = sprintf('%d %s', $this->game->tick(), $text);
    }

    public function lastEvent(): string
    {
        return $this->events === [] ? '' : $this->events[array_key_last($this->events)];
    }

    public function note(string $goal, string $text): void
    {
        $this->notes[$goal] = $text;
    }

    /** @param bool $hopping building, loading and flying ships */
    public function action(bool $hopping): void
    {
        if ($this->has(self::START)) {
            ++$this->actions['all'];
            $this->actions['hopping'] += $hopping ? 1 : 0;
        }
    }

    /**
     * @param int     $supplies water, food and oxygen, this much of each for all ships
     * @param ?string $goal     the target of a colony flight
     */
    public function flight(string $way, int $ticks, int $supplies, ?string $goal = null): void
    {
        if ($this->has(self::START)) {
            $this->flights[] = ['goal' => $goal, 'way' => $way, 'launch' => $this->game->tick(), 'ticks' => $ticks, 'supplies' => $supplies];
        }
    }

    /** @param array<string, array<string, int>> $ways way of travelling => system => ticks */
    public function compareReach(string $goal, array $ways): void
    {
        $this->reach[$goal] = ['tick' => $this->game->tick(), 'ways' => $ways];
    }

    public function waited(string $reason): void
    {
        $phase = $this->phase();
        if ($phase !== null) {
            $this->waits[$phase][$reason] = ($this->waits[$phase][$reason] ?? 0) + 1;
        }
    }

    public function refused(string $step, DomainException $e): void
    {
        $key = (new \ReflectionClass($e))->getShortName();
        $this->refusals[$key] ??= [
            'count' => 0,
            'first' => $this->game->tick(),
            'text' => sprintf('[%s] %s', $step, $this->game->service(RefusalText::class)->for($e)),
        ];
        ++$this->refusals[$key]['count'];
    }

    /** Once per tick, right after it ran. */
    public function afterTick(): void
    {
        $tick = $this->game->tick();
        foreach ($this->game->planets() as $planet) {
            $id = (string) $planet->getId();
            if (!isset($this->colonies[$id])) {
                $system = $this->game->systemLabel($planet);
                $goal = match (true) {
                    $planet->isHomePlanet() => 'home',
                    $system === 'S0' => 'home' . (int) count($this->colonies),
                    default => $system,
                };
                $this->colonies[$id] = ['goal' => $goal, 'type' => $planet->getType()->getLabel(), 'size' => $planet->getSize()->getLabel(), 'founded' => $tick, 'shortage' => null];
                $this->reach($goal);
                foreach ($planet->getResourceDeposits() as $deposit) {
                    match ($deposit->getResourceType()) {
                        ResourceType::PLASTIC_RESIN => $this->reach('resin'),
                        ResourceType::TRITIUM_ORE => $this->reach('tritium'),
                        default => null,
                    };
                }
            }
            if ($this->isShort($planet)) {
                $this->colonies[$id]['shortage'] ??= $tick;
            }
        }
        for ($stage = 1; $stage <= $this->game->completedStages(); ++$stage) {
            $this->reach('stage' . $stage);
        }
    }

    /** @return array<string, mixed> */
    public function report(): array
    {
        foreach ($this->game->planets() as $planet) {
            $this->colonies[(string) $planet->getId()] += [
                'people' => sprintf('%d/%d', $planet->getPopulation()->getTotal(), $planet->getPopulation()->getCap()),
                'slots' => sprintf('%d/%d', $planet->getBuildingSlotsUsed(), $planet->getEffectiveBuildingSlotCap($this->game->now())),
                'stock' => $this->stock($planet),
                'buildings' => $this->buildings($planet),
            ];
        }

        return [
            'ticks' => $this->game->tick(),
            'milestones' => $this->milestones,
            'waits' => array_map(static function (array $waits): array {
                arsort($waits);

                return $waits;
            }, $this->waits),
            'flights' => $this->flights,
            'actions' => $this->actions,
            'notes' => $this->notes,
            'reach' => $this->reach,
            'colonies' => array_values($this->colonies),
            'routes' => $this->routes(),
            'refusals' => $this->refusals,
            'events' => $this->events,
        ];
    }

    /** @return list<string> each open trade route with what it does or waits for */
    private function routes(): array
    {
        $text = $this->game->service(RefusalText::class);

        return array_map(function (TradeRoute $route) use ($text): string {
            $wait = $this->game->service(TradeRouteProcessor::class)->waiting($route, $this->game->now());
            $goods = [...$route->getOutboundGoods(), ...$route->getReturnGoods()];

            return sprintf(
                '%s > %s (%s), %d Etappen, %s, %s%s',
                $this->game->systemLabel($route->getSourcePlanet()),
                $this->game->systemLabel($route->getTargetPlanet()),
                implode(', ', array_map(static fn (RouteGood $good): string => $good->resource->value, $goods)),
                $route->getTripCounter(),
                $route->getStatus()->value,
                $route->getCurrentLeg()->value,
                match (true) {
                    $route->getPauseReason() !== null => ': ' . $text->forPausedRoute($route->getPauseReason()),
                    $wait !== null => ': ' . $text->forWaitingRoute($wait),
                    default => '',
                },
            );
        }, $this->game->service(TradeRouteRepository::class)->findOpenByPlayer($this->game->player()));
    }

    private function buildings(Planet $planet): string
    {
        $names = [];
        foreach ($planet->getBuildings() as $building) {
            $names[] = $building->getType()->value . $building->getLevel();
        }
        sort($names);

        return implode(' ', $names);
    }

    /** @return array<string, int> */
    private function stock(Planet $planet): array
    {
        $stock = [];
        foreach ($planet->getResources() as $resource) {
            $stock[$resource->getType()->value] = $resource->getAmount();
        }
        ksort($stock);

        return $stock;
    }

    /** Empty store and less production than demand: people die in the next tick. */
    private function isShort(Planet $planet): bool
    {
        $people = $planet->getPopulation()->getTotal();
        foreach ((new PopulationConsumptionConfig())->getSupplies($planet->getType()) as $resource) {
            $demand = (new PopulationConsumptionConfig())->getDemandPerTick($resource, $planet->getType(), $people);
            $output = (new RenewableProductionConfig())->getOutputPerTick($planet, $resource, $this->game->now());
            if ($planet->getResourceAmount($resource) === 0 && $output < $demand) {
                return true;
            }
        }

        return false;
    }
}
