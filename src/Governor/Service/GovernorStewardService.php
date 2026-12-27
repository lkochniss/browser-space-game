<?php

declare(strict_types=1);

namespace App\Governor\Service;

use App\Building\Service\BuildBuildingCommandService;
use App\Building\Service\UpgradeBuildingCommandService;
use App\Building\ValueObject\BuildingId;
use App\Fleet\ValueObject\FleetId;
use App\GameState\Service\SupplyForecastService;
use App\Governor\Model\GovernorPost;
use App\Governor\Repository\GovernorPostRepository;
use App\Governor\ValueObject\GovernorDeed;
use App\Governor\ValueObject\GovernorExport;
use App\Governor\ValueObject\GovernorNeed;
use App\Governor\ValueObject\GovernorPlan;
use App\Governor\ValueObject\GovernorProject;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\Resource\Service\PopulationConsumptionConfig;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Exception\InsufficientShipSuppliesException;
use App\Trade\Model\TradeRoute;
use App\Trade\Repository\TradeRouteRepository;
use App\Trade\Service\CreateTradeRouteCommandService;
use App\Trade\ValueObject\TradeRouteLeg;
use App\Trade\ValueObject\TradeRoutePauseReason;
use App\Trade\ValueObject\TradeRouteStatus;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Ramsey\Uuid\Uuid;
use Throwable;

/**
 * T-348: Lässt die Gouverneure eines Spielers im Welt-Tick handeln. Sie nutzen dieselben Aktionen wie er, mit der Zeit des Ticks.
 *
 * Je Tick tut jeder höchstens eins: einen Bau beginnen, wenn keiner von ihm läuft, sonst eine Handelsroute anlegen. IDs entstehen aus
 * Amt und Tick, damit ein langer Sprung denselben Stand ergibt wie viele kurze.
 */
readonly class GovernorStewardService
{
    public function __construct(
        private EntityManagerInterface $em,
        private GovernorPostRepository $posts,
        private GovernorPlanner $planner,
        private GovernorExportPlanner $exports,
        private BuildBuildingCommandService $build,
        private UpgradeBuildingCommandService $upgrade,
        private CreateTradeRouteCommandService $createRoute,
        private TradeRouteRepository $routes,
        private SupplyForecastService $forecast,
        private PopulationConsumptionConfig $consumption,
        private LoggerInterface $logger,
    ) {
    }

    public function runTickForPlayer(Player $player, DateTimeImmutable $at): void
    {
        $posts = $this->posts->findByPlayer($player);
        if ($posts === []) {
            return;
        }
        $this->guardRoutes($posts, $player, $at);
        $plans = $this->plansFor($posts, $at);
        foreach ($posts as $post) {
            try {
                $this->act($post, $plans, $at);
            } catch (Throwable $e) {
                // Wie bei den Handelsrouten: ein Fehler hält nicht die Welt an. Ist der EntityManager zu, muss der Tick zurückrollen.
                if (!$this->em->isOpen()) {
                    throw $e;
                }
                $this->logger->error('Governor {post} failed: {message}', ['post' => (string) $post->getId(), 'message' => $e->getMessage(), 'exception' => $e]);
            }
        }
    }

    /**
     * @param list<GovernorPost> $posts
     *
     * @return array<string, GovernorPlan> Planeten-ID => Plan, leer solange sein Bau läuft
     */
    public function plansFor(array $posts, DateTimeImmutable $now): array
    {
        $plans = [];
        foreach ($posts as $post) {
            $plans[(string) $post->getPlanet()->getId()] = $post->getRunningProject($now) === null
                ? $this->planner->plan($post->getPlanet(), $now)
                : new GovernorPlan();
        }

        return $plans;
    }

    /** @param array<string, GovernorPlan> $plans */
    private function act(GovernorPost $post, array $plans, DateTimeImmutable $at): void
    {
        $plan = $plans[(string) $post->getPlanet()->getId()];
        if ($plan->project !== null) {
            $this->start($post, $plan->need, $plan->project, $at);

            return;
        }
        $export = $this->exports->find($post, $plans, $at);
        if ($export instanceof GovernorExport) {
            $this->openRoute($post, $export, $at);
        } elseif ($export?->cause instanceof InsufficientShipSuppliesException) {
            $supplies = array_map(ResourceType::from(...), array_keys($export->cause->missing));
            $project = $this->planner->planShipSupplier($post->getPlanet(), $supplies, $at);
            if ($project !== null) {
                $this->start($post, GovernorNeed::EXPORT, $project, $at);
            }
        }
    }

    private function start(GovernorPost $post, GovernorNeed $need, GovernorProject $project, DateTimeImmutable $at): void
    {
        $planet = $post->getPlanet();
        $deed = GovernorDeed::construction($at, $need, $project);
        $building = $project->building === null
            ? $this->build->buildAt($planet, $project->type, $project->storageKind, $at, new BuildingId($this->idFor($post, 'building', $at)))
            : $this->upgrade->upgradeAt($planet, $project->building, $project->storageKind, $at);
        $post->startProject($building, $deed);
        $this->em->flush();
    }

    private function openRoute(GovernorPost $post, GovernorExport $export, DateTimeImmutable $at): void
    {
        $this->createRoute->createFixed(
            $post->getGovernor()->getOwner()->getId(),
            $export->ship->getId(),
            $post->getPlanet()->getId(),
            $export->target->getId(),
            $export->goods,
            [],
            $at,
            GovernorExportPlanner::routeId($post, $export->ship, $export->target),
            new FleetId($this->idFor($post, 'fleet', $at)),
        );
        $post->report(GovernorDeed::route($at, $export));
        $this->em->flush();
    }

    /**
     * Auch der Tank einer Route zehrt am Vorrat des Planeten. Wird der knapp, hält der Gouverneur seine Routen am Start an und setzt
     * sie fort, sobald er wieder reicht. Was unterwegs ist, fliegt zu Ende.
     *
     * @param list<GovernorPost> $posts
     */
    private function guardRoutes(array $posts, Player $player, DateTimeImmutable $at): void
    {
        $changed = false;
        foreach ($this->routes->findOpenByPlayer($player) as $route) {
            $post = self::postOf($route, $posts);
            if ($post === null || $route->getCurrentLeg() !== TradeRouteLeg::AT_SOURCE) {
                continue;
            }
            $isShort = $this->isShort($post->getPlanet(), $at);
            if ($isShort && $route->getStatus()->isRunning()) {
                $route->pause(TradeRoutePauseReason::GOVERNOR);
                $changed = true;
            } elseif (!$isShort && $route->getStatus() === TradeRouteStatus::PAUSED && $route->getPauseReason() === TradeRoutePauseReason::GOVERNOR) {
                $route->resume();
                $changed = true;
            }
        }
        if ($changed) {
            $this->em->flush();
        }
    }

    /** @param list<GovernorPost> $posts */
    private static function postOf(TradeRoute $route, array $posts): ?GovernorPost
    {
        foreach ($posts as $post) {
            if ($post->getPlanet() === $route->getSourcePlanet()
                && GovernorExportPlanner::routeId($post, $route->getBoundShip(), $route->getTargetPlanet())->equals($route->getId())) {
                return $post;
            }
        }

        return null;
    }

    private function isShort(Planet $planet, DateTimeImmutable $at): bool
    {
        foreach ($this->consumption->getSupplies($planet->getType()) as $supply) {
            if ($this->forecast->ticksLeft($planet, $supply, $at) !== null) {
                return true;
            }
        }

        return false;
    }

    private function idFor(GovernorPost $post, string $kind, DateTimeImmutable $at): string
    {
        return Uuid::uuid5((string) $post->getId(), sprintf('%s:%d', $kind, $at->getTimestamp()))->toString();
    }
}
