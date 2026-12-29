<?php

declare(strict_types=1);

namespace App\GameState\Service;

use App\Common\Interface\ClockInterface;
use App\Crew\Exception\CrewCapReachedException;
use App\Crew\Exception\MissingAcademyException;
use App\Crew\Model\Crew;
use App\Crew\Repository\CrewRepository;
use App\Crew\ValueObject\CrewStatus;
use App\Crew\ValueObject\CrewType;
use App\GameState\ValueObject\CrewMemberStatus;
use App\GameState\ValueObject\DurationLabel;
use App\GameState\ValueObject\GovernorStatus;
use App\GameState\ValueObject\GovernorTaskStatus;
use App\GameState\ValueObject\ObjectLabel;
use App\Governor\Model\GovernorPost;
use App\Governor\Repository\GovernorPostRepository;
use App\Governor\Service\GovernorExportPlanner;
use App\Governor\Service\GovernorPlanner;
use App\Governor\Service\GovernorStewardService;
use App\Governor\Service\GovernorTaskPlanner;
use App\Governor\Service\GovernorTaskService;
use App\Governor\ValueObject\GovernorBlocker;
use App\Governor\ValueObject\GovernorBlockerReason;
use App\Governor\ValueObject\GovernorDeed;
use App\Governor\ValueObject\GovernorNeed;
use App\Governor\ValueObject\GovernorPlan;
use App\Governor\ValueObject\GovernorTask;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\Resource\Service\ResourceVolumeConfig;
use App\Resource\ValueObject\ResourceType;
use App\Trade\Model\TradeRoute;
use App\Trade\Repository\TradeRouteRepository;
use App\Trade\Service\TradeRouteLoadPlanner;
use App\Trade\Service\TradeRouteProcessor;
use App\Trade\ValueObject\TradeRouteStatus;
use DateTimeImmutable;

/** T-348: Gouverneure und Kader für die Web-Seiten. Nur lesend, die Gründe kommen aus derselben Planung wie im Welt-Tick. */
readonly class GovernorOverviewService
{
    /** Das Wichtigste reicht: ist es behoben, rückt das Nächste nach. */
    private const BLOCKERS_SHOWN = 3;

    public function __construct(
        private CrewRepository $crew,
        private GovernorPostRepository $posts,
        private GovernorStewardService $steward,
        private GovernorExportPlanner $exports,
        private GovernorPlanner $planner,
        private GovernorTaskPlanner $tasks,
        private TradeRouteRepository $routes,
        private TradeRouteProcessor $processor,
        private RefusalText $refusals,
        private ClockInterface $clock,
    ) {
    }

    /** @return array<string, GovernorStatus> Planeten-ID => Gouverneur im Amt */
    public function governors(Player $player): array
    {
        $now = $this->clock->now();
        $posts = $this->posts->findByPlayer($player);
        $plans = $this->steward->plansFor($posts, $now);
        $routes = $posts === [] ? [] : $this->routes->findOpenByPlayer($player);
        $goods = [];
        foreach (ResourceType::cases() as $type) {
            if (GovernorTaskService::isProducible($type)) {
                $goods[$type->value] = $type->getLabel();
            }
        }

        $governors = [];
        foreach ($posts as $post) {
            $planet = $post->getPlanet();
            $project = $post->getRunningProject($now);
            $governors[(string) $planet->getId()] = new GovernorStatus(
                id: (string) $post->getGovernor()->getId(),
                name: ObjectLabel::crew($post->getGovernor()),
                running: $project === null ? null : sprintf('%s Stufe %d', $project->getType()->getLabel(), $project->getLevel()),
                remainingSeconds: $project === null ? null : DurationLabel::secondsUntil($project->getFinishedAt(), $now),
                report: array_map(
                    fn (GovernorDeed $deed): array => ['at' => $deed->at()->format('d.m.Y H:i'), 'text' => $this->describe($deed, $player)],
                    $post->getReport(),
                ),
                blockers: $this->blockers($post, $plans, $now),
                task: $this->task($post, $plans[(string) $planet->getId()], $routes, $now),
                targets: self::targets($player, $planet),
                goods: $goods,
            );
        }

        return $governors;
    }

    /** @return array<string, string> */
    private static function targets(Player $player, Planet $source): array
    {
        $targets = [];
        foreach ($player->getPlanets() as $planet) {
            if ($planet !== $source && $planet->isOwnedBy($player)) {
                $targets[(string) $planet->getId()] = ObjectLabel::planet($planet);
            }
        }

        return $targets;
    }

    /** @param list<TradeRoute> $routes offene Routen des Spielers */
    private function task(GovernorPost $post, GovernorPlan $plan, array $routes, DateTimeImmutable $now): ?GovernorTaskStatus
    {
        $task = $post->getTask();
        if ($task === null) {
            return null;
        }
        $target = $task->targetOf($post->getGovernor()->getOwner());
        $route = GovernorTaskPlanner::routeOf($post, $task, $routes);
        $counted = $route ?? ($target === null ? null : $this->routes->findEndedDaily($post->getPlanet(), $target, $task->resource, $now));
        $today = $counted?->getLandedToday($now) ?? 0;
        $yesterday = $counted?->getLandedYesterday($now) ?? 0;
        $goal = $target === null ? $task->perDay : $task->reachablePerDay($target, $now);

        return new GovernorTaskStatus(
            $task->resource->value,
            $task->resource->getLabel(),
            $task->targetPlanetId,
            $target === null ? 'ein Planet, der dir nicht mehr gehört' : ObjectLabel::planet($target),
            $task->perDay,
            $today,
            $yesterday,
            max($today, $yesterday) >= $goal,
            $today >= $goal && $target !== null ? [] : $this->taskReasons($post, $task, $target, $route, $plan, $yesterday >= $goal, $yesterday, $now),
        );
    }

    /**
     * @param bool $isReached gestern kam alles an: dann zählt nur, was die Lieferung jetzt ganz anhält
     *
     * @return list<string>
     */
    private function taskReasons(
        GovernorPost $post,
        GovernorTask $task,
        ?Planet $target,
        ?TradeRoute $route,
        GovernorPlan $plan,
        bool $isReached,
        int $yesterday,
        DateTimeImmutable $now,
    ): array {
        $of = fn (GovernorBlockerReason $reason): string => $this->refusals->forGovernor(new GovernorBlocker(GovernorNeed::TASK, $reason, resource: $task->resource));
        if ($target === null) {
            return [$of(GovernorBlockerReason::TARGET_LOST)];
        }
        $reasons = [];
        if ($route === null) {
            $ship = $this->tasks->findShip($post, $task, $target, $now);
            if ($ship instanceof GovernorBlocker) {
                $reasons[] = $this->refusals->forGovernor($ship);
            }
        } elseif ($route->getStatus() === TradeRouteStatus::PAUSED) {
            $reasons[] = $this->refusals->forPausedRoute($route->getPauseReason());
        }
        if ($isReached) {
            return $reasons;
        }

        // Während er baut, ist der Plan des Ticks leer. Was danach fehlt, steht trotzdem fest.
        $running = $post->getRunningProject($now);
        $blockers = ($running === null ? $plan : $this->planner->plan($post->getPlanet(), $now, $task))->taskBlockers;
        array_push($reasons, ...array_map($this->refusals->forGovernor(...), array_slice($blockers, 0, self::BLOCKERS_SHOWN)));
        if ($reasons !== [] || $route === null) {
            return $reasons;
        }
        $wait = $this->processor->waiting($route);
        if ($wait !== null) {
            return [$this->refusals->forWaitingRoute($wait)];
        }

        return $yesterday > 0 && $running === null && $plan->project === null ? [$of(self::limitOf($route, $task->reachablePerDay($target, $now) - $yesterday, $now))] : [];
    }

    /** @param int $missing so viel fehlte gestern. Das Schiff ist unterwegs, die Menge fehlte trotzdem. Ein größeres hülfe nur, wenn es hier mehr zu laden und dort Platz gäbe. */
    private static function limitOf(TradeRoute $route, int $missing, DateTimeImmutable $now): GovernorBlockerReason
    {
        $good = $route->getOutboundGoods()[0];
        $hold = intdiv(100 * $route->getBoundShip()->getCargoVolumeCapacity(), max(1, (int) round(100 * ResourceVolumeConfig::getMultiForResource($good->resource))));

        return match (true) {
            $missing * ResourceVolumeConfig::getMultiForResource($good->resource) < TradeRouteLoadPlanner::MIN_LOAD * $route->getBoundShip()->getCargoVolumeCapacity() => GovernorBlockerReason::REST_TOO_SMALL,
            $route->getTargetPlanet()->maxAddableQuantity($good->resource, $hold, $now) < min($hold, $good->target) => GovernorBlockerReason::TARGET_FULL,
            $route->getSourcePlanet()->getResourceAmount($good->resource) - (int) $good->reserve < $hold => GovernorBlockerReason::SOURCE_LOW,
            default => GovernorBlockerReason::SHIP_TOO_SLOW,
        };
    }

    /** @return array<string, string> Crew-ID => Name der freien Gouverneure */
    public function idleGovernors(Player $player): array
    {
        $idle = [];
        foreach ($this->crew->findIdleByPlayer($player) as $crew) {
            if ($crew->getType() === CrewType::GOVERNOR) {
                $idle[(string) $crew->getId()] = ObjectLabel::crew($crew);
            }
        }
        asort($idle);

        return $idle;
    }

    /** @return list<CrewMemberStatus> alle Lebenden, Gouverneure zuerst */
    public function crew(Player $player): array
    {
        $now = $this->clock->now();
        $posts = [];
        foreach ($this->posts->findByPlayer($player) as $post) {
            $posts[(string) $post->getGovernor()->getId()] = $post->getPlanet();
        }
        $members = [];
        foreach ($this->crew->findByPlayer($player) as $crew) {
            if ($crew->getStatus() !== CrewStatus::DEAD) {
                $members[] = $this->member($crew, $posts[(string) $crew->getId()] ?? null, $now);
            }
        }
        usort($members, static fn (CrewMemberStatus $a, CrewMemberStatus $b): int => strcmp($b->name, $a->name));

        return $members;
    }

    /** Warum sich gerade kein Gouverneur ausbilden lässt, NULL wenn es geht. */
    public function trainingBlocker(Player $player): ?string
    {
        $now = $this->clock->now();
        $alive = $this->crew->countAliveByPlayer($player);
        $cap = $player->getCrewCap($now);

        return match (true) {
            !$player->hasAnyAcademy($now) => $this->refusals->for(new MissingAcademyException()),
            $alive >= $cap => $this->refusals->for(new CrewCapReachedException($alive, $cap)),
            default => null,
        };
    }

    public function trainingDuration(Player $player): string
    {
        return DurationLabel::fromSeconds(CrewType::GOVERNOR->getTrainingDurationSeconds(
            $this->crew->countAliveByPlayerAndType($player, CrewType::GOVERNOR),
        ));
    }

    private function member(Crew $crew, ?Planet $planet, DateTimeImmutable $now): CrewMemberStatus
    {
        $ship = $crew->getAssignedShip();

        return new CrewMemberStatus(
            id: (string) $crew->getId(),
            name: ObjectLabel::crew($crew),
            status: $crew->getStatus()->getLabel(),
            place: match (true) {
                $planet !== null => ObjectLabel::planet($planet),
                $ship !== null => ObjectLabel::ship($ship),
                default => null,
            },
            planetId: $planet === null ? null : (string) $planet->getId(),
            remainingSeconds: $crew->getStatus() === CrewStatus::TRAINING ? DurationLabel::secondsUntil($crew->getTrainingFinishedAt(), $now) : null,
        );
    }

    /**
     * @param array<string, GovernorPlan> $plans
     *
     * @return list<string>
     */
    private function blockers(GovernorPost $post, array $plans, DateTimeImmutable $now): array
    {
        if ($post->getPlanet()->getPopulation()->getTotal() === 0) {
            return ['Hier lebt niemand, für den er etwas tun könnte.'];
        }
        $blockers = array_slice($plans[(string) $post->getPlanet()->getId()]->blockers, 0, self::BLOCKERS_SHOWN);
        $export = $this->exports->find($post, $plans, $now);
        if ($export instanceof GovernorBlocker) {
            $blockers[] = $export;
        }

        return array_map($this->refusals->forGovernor(...), $blockers);
    }

    private function describe(GovernorDeed $deed, Player $player): string
    {
        if ($deed->building !== null) {
            return sprintf(
                '%s: %s Stufe %d%s begonnen.',
                $deed->need->getLabel(),
                $deed->building->getLabel(),
                $deed->level,
                $deed->storageKind === null ? '' : sprintf(' (%s)', $deed->storageKind->getLabel()),
            );
        }
        $target = 'einem Planeten, der dir nicht mehr gehört';
        foreach ($player->getPlanets() as $planet) {
            if ((string) $planet->getId() === $deed->targetPlanetId) {
                $target = ObjectLabel::planet($planet);
            }
        }

        return sprintf(
            '%s: Handelsroute nach %s angelegt (%s).',
            $deed->need->getLabel(),
            $target,
            implode(', ', array_map(static fn (ResourceType $type): string => $type->getLabel(), $deed->goods)),
        );
    }
}
