<?php

declare(strict_types=1);

namespace App\Governor\Service;

use App\Fleet\Service\DriveService;
use App\Fleet\Service\FlightPlanner;
use App\Governor\Model\GovernorPost;
use App\Governor\ValueObject\GovernorBlocker;
use App\Governor\ValueObject\GovernorBlockerReason;
use App\Governor\ValueObject\GovernorNeed;
use App\Governor\ValueObject\GovernorTask;
use App\Governor\ValueObject\GovernorTaskFuel;
use App\Planet\Model\Planet;
use App\Resource\Service\ResourceVolumeConfig;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Trade\Model\TradeRoute;
use App\Trade\Repository\TradeRouteRepository;
use App\Trade\Service\RoundTripPlanner;
use App\Trade\ValueObject\RouteGood;
use App\Trade\ValueObject\RouteSupplies;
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
        private RoundTripPlanner $roundTrips,
        private FlightPlanner $flights,
        private DriveService $drives,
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
        $reason = null;
        foreach ($this->largestFirst($planet, $task, $target, $now) as $ship) {
            if ($ship->getCargoVolumeCapacity() <= 0) {
                continue;
            }
            if ($this->routes->find(self::routeId($post, $task, $ship)) !== null) {
                $reason ??= $blocker(GovernorBlockerReason::ROUTE_ENDED);
                continue;
            }
            try {
                // T-358: Dieselbe Planung wie beim Anlegen der Route. Fehlt nur hier Vorrat, lehnt sie nicht ab: dann wartet die Route am Start.
                $this->roundTrips->plan([$ship], $planet, $target, $player, [new RouteGood($task->resource, $task->perDay)], $now);
            } catch (DomainException $e) {
                $reason ??= $blocker(GovernorBlockerReason::REFUSED, $e);
                continue;
            }

            return $ship;
        }

        return $reason ?? $blocker(GovernorBlockerReason::NO_TRANSPORTER);
    }

    /**
     * Vorrat, den die Flüge der Aufgabe hier kosten, samt Rückflug (T-358): mit dem Schiff ihrer Route, sonst mit dem größten freien.
     * Ein weiter Flug braucht mehr, als eine satte Kolonie von selbst liegen hat, dann käme das Schiff nie los. Gerechnet mit dem direkten
     * Flug: die Routensuche ist für jeden Tick zu teuer, und mit Zwischenstopps kostet die Fahrt hier höchstens weniger.
     */
    public function fuel(Planet $planet, GovernorTask $task, Planet $target, DateTimeImmutable $now): GovernorTaskFuel
    {
        $ship = null;
        foreach ($this->routes->findOpenDailyFrom($planet) as $route) {
            if ($route->getTargetPlanet() === $target && $route->getOutboundGoods()[0]->resource === $task->resource) {
                $ship = $route->getBoundShip();
            }
        }
        $ship ??= $this->largestFirst($planet, $task, $target, $now)[0] ?? null;
        $player = $planet->getPlayer();
        if ($ship === null || $player === null) {
            return new GovernorTaskFuel();
        }

        $drives = $this->drives->drivesOf($player);
        $speed = $ship->getType()->getSpeed();
        try {
            $out = $this->flights->flight($planet, $target, $player, $speed, $drives);
            $back = $this->flights->flight($target, $planet, $player, $speed, $drives);
        } catch (DomainException) {
            return new GovernorTaskFuel();
        }
        $perTrip = $out->supplies() + $back->supplies();
        $aboard = max(0, $perTrip - $drives->tankTicks($ship->getType()));
        $hold = $ship->getCargoVolumeCapacity() - RouteSupplies::volumeOf(array_fill_keys(array_column(Ship::TANK_RESOURCES, 'value'), $aboard));
        $trips = min(
            (int) ceil($task->perDay * ResourceVolumeConfig::getMultiForResource($task->resource) / max(1.0, $hold)),
            (int) ceil(TradeRoute::DAILY_TRIP_TICKS / ($out->ticks() + $back->ticks())),
        );

        return new GovernorTaskFuel($perTrip, $perTrip * $trips);
    }

    /**
     * Freie Transporter. Ware der Aufgabe und übriger Flugvorrat dürfen noch an Bord sein: beides kommt nicht von Bord, solange das Lager
     * hier voll ist oder der Raumhafen fehlt, und das Schiff fiele sonst für jede neue Aufgabe aus.
     *
     * @return list<Ship>
     */
    private function largestFirst(Planet $planet, GovernorTask $task, Planet $target, DateTimeImmutable $now): array
    {
        $allowed = array_fill_keys(array_column(Ship::TANK_RESOURCES, 'value'), PHP_INT_MAX);
        // Mehr als die Tagesmenge landete sonst mit der ersten Fahrt.
        $allowed[$task->resource->value] = $target->getCargoLanding($now)->cargoFor($task->perDay);
        $free = $this->exports->freeTransporters($planet, $now, $allowed);
        usort($free, static fn (Ship $a, Ship $b): int => [$b->getCargoVolumeCapacity(), (string) $a->getId()] <=> [$a->getCargoVolumeCapacity(), (string) $b->getId()]);

        return $free;
    }
}
