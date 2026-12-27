<?php

declare(strict_types=1);

namespace App\Governor\Service;

use App\Fleet\Service\FlightRouter;
use App\Governor\Model\GovernorPost;
use App\Governor\ValueObject\GovernorBlocker;
use App\Governor\ValueObject\GovernorBlockerReason;
use App\Governor\ValueObject\GovernorNeed;
use App\Governor\ValueObject\GovernorTask;
use App\Planet\Model\Planet;
use App\Ship\Exception\InsufficientShipSuppliesException;
use App\Ship\Model\Ship;
use App\Trade\Model\TradeRoute;
use App\Trade\Repository\TradeRouteRepository;
use App\Trade\ValueObject\TradeRouteId;
use App\Trade\ValueObject\TradeRouteStatus;
use DateTimeImmutable;
use DomainException;
use Ramsey\Uuid\Uuid;

/** T-349: Die Route zu einer Aufgabe. Nur lesend, Welt-Tick und Planetenseite fragen dieselbe Rechnung. */
readonly class GovernorTaskPlanner
{
    public function __construct(
        private TradeRouteRepository $routes,
        private GovernorExportPlanner $exports,
        private FlightRouter $router,
    ) {
    }

    /** Beendet der Spieler sie, legt der Gouverneur sie für diese Aufgabe mit diesem Schiff nicht wieder an. */
    public static function routeId(GovernorPost $post, GovernorTask $task, Ship $ship): TradeRouteId
    {
        return new TradeRouteId(Uuid::uuid5((string) $post->getId(), sprintf('task:%s:%s', $task->id, $ship->getId())));
    }

    /** @param list<TradeRoute> $routes */
    public static function routeOf(GovernorPost $post, GovernorTask $task, array $routes): ?TradeRoute
    {
        foreach ($routes as $route) {
            if ($route->isDaily() && $route->getStatus() !== TradeRouteStatus::CANCELLED
                && $route->getSourcePlanet() === $post->getPlanet()
                && (string) $route->getTargetPlanet()->getId() === $task->targetPlanetId
                && $route->getOutboundGoods()[0]->resource === $task->resource) {
                return $route;
            }
        }

        return null;
    }

    /** Das Schiff mit dem größten Laderaum, das hier frei liegt und das Ziel erreicht, oder warum es keins gibt. */
    public function findShip(GovernorPost $post, GovernorTask $task, Planet $target, DateTimeImmutable $now): Ship|GovernorBlocker
    {
        $blocker = static fn (GovernorBlockerReason $reason, ?DomainException $cause = null): GovernorBlocker
            => new GovernorBlocker(GovernorNeed::TASK, $reason, resource: $task->resource, cause: $cause);
        if (!$target->getCargoLanding($now)->accepts($task->resource)) {
            return $blocker(GovernorBlockerReason::NO_SPACEPORT);
        }

        $planet = $post->getPlanet();
        $player = $post->getGovernor()->getOwner();
        $free = $this->exports->freeTransporters($planet, $now);
        usort($free, static fn (Ship $a, Ship $b): int => [$b->getCargoVolumeCapacity(), (string) $a->getId()] <=> [$a->getCargoVolumeCapacity(), (string) $b->getId()]);
        $reason = null;
        foreach ($free as $ship) {
            if ($ship->getCargoVolumeCapacity() <= 0) {
                continue;
            }
            if ($this->routes->find(self::routeId($post, $task, $ship)) !== null) {
                $reason ??= $blocker(GovernorBlockerReason::ROUTE_ENDED);
                continue;
            }
            try {
                $this->router->route([$ship], $planet, $target, $player, $ship->getType()->getSpeed());
            } catch (InsufficientShipSuppliesException) {
                // Die Route wartet am Start, bis der Vorrat reicht. Für ihn sorgt der Gouverneur.
            } catch (DomainException $e) {
                $reason ??= $blocker(GovernorBlockerReason::REFUSED, $e);
                continue;
            }

            return $ship;
        }

        return $reason ?? $blocker(GovernorBlockerReason::NO_TRANSPORTER);
    }
}
