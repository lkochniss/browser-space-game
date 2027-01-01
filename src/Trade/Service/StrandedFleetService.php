<?php

declare(strict_types=1);

namespace App\Trade\Service;

use App\Fleet\Exception\InterSystemTravelLockedException;
use App\Fleet\Model\Fleet;
use App\Fleet\Repository\FleetRepository;
use App\Fleet\Service\DriveService;
use App\Fleet\Service\FleetRouteService;
use App\Fleet\Service\FlightPlanner;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\Ship\Exception\FlightOutOfRangeException;
use App\Ship\Exception\InsufficientShipSuppliesException;
use App\Ship\Model\Ship;
use App\Ship\Service\ShipTankService;
use App\Tick\ValueObject\TickLength;
use App\Trade\Model\TradeRoute;
use App\Trade\Repository\TradeRouteRepository;
use App\Trade\ValueObject\TradeRouteWaitReason;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-358: Notheimflug. Wer STRANDED_TICKS lang aus Mangel an Vorrat nicht wegkommt, fliegt leer nach Hause
 * (`FleetRouteService::flyHomeEmpty()`): zur Quelle der Handelsroute, sonst zum nächsten eigenen Planeten (T-366: oder Heimatplaneten).
 *
 * Fest sitzt eine Flotte, wenn ihre Route oder ihr Flug mit Zwischenstopps auf Vorrat wartet, sonst nach einem Flug, wenn Tank, Bestand und
 * Fracht nicht einmal bis zum nächsten eigenen Planeten reichen. Zu Hause (Quelle der Route, Heimatplanet) sitzt niemand fest.
 *
 * T-366: Das gilt auch für frisch gebildete und schon einmal notgeflogene Flotten. Ohne eigene Quelle der Route fliegen sie zum
 * Heimatplaneten statt zum nächsten: dort sitzen sie nicht fest, sonst pendelten sie zwischen zwei leeren Kolonien.
 */
readonly class StrandedFleetService
{
    public const STRANDED_TICKS = 96;

    public function __construct(
        private FleetRepository $fleets,
        private TradeRouteRepository $tradeRoutes,
        private TradeRouteProcessor $processor,
        private FleetRouteService $routes,
        private FlightPlanner $planner,
        private ShipTankService $tanks,
        private DriveService $drives,
        private EntityManagerInterface $em,
    ) {
    }

    /** Nur im Welt-Tick aufrufen, nach Routen, Produktion und wartenden Flotten: was bis dahin nicht fliegt, wartet. */
    public function runTickForPlayer(Player $player, DateTimeImmutable $at): void
    {
        $docked = $this->fleets->findDockedFleets($player);
        if ($docked === []) {
            return;
        }
        $routes = $this->routesByFleet($player);
        foreach ($docked as $fleet) {
            $route = $routes[(string) $fleet->getId()] ?? null;
            if (!$this->isStranded($fleet, $route, $at)) {
                $fleet->setStrandedSince(null);
                continue;
            }
            $since = $fleet->getStrandedSince();
            if ($since === null) {
                $fleet->setStrandedSince($at);
            } elseif ($at->getTimestamp() - $since->getTimestamp() >= self::STRANDED_TICKS * TickLength::SECONDS) {
                $this->sendHome($fleet, $route, $at);
            }
        }
        $this->em->flush();
    }

    /**
     * T-366: Sekunden bis zum Notheimflug für die Warnung, NULL, wenn die Flotte nicht (mehr) festsitzt. Ändert nichts: ein gerade
     * gelieferter Vorrat zählt sofort, nicht erst mit dem nächsten Tick.
     */
    public function secondsUntilEmergencyFlight(Fleet $fleet, DateTimeImmutable $now): ?int
    {
        $since = $fleet->getStrandedSince();
        if ($since === null || !$fleet->isDocked()) {
            return null;
        }
        $route = $this->routesByFleet($fleet->getPlayer())[(string) $fleet->getId()] ?? null;
        if (!$this->isStranded($fleet, $route, $now) || $this->destinationOf($fleet, $route) === null) {
            return null;
        }

        return max(0, $since->getTimestamp() + self::STRANDED_TICKS * TickLength::SECONDS - $now->getTimestamp());
    }

    /** @return array<string, TradeRoute> Flotten-ID => ihre offene Route */
    private function routesByFleet(Player $player): array
    {
        $routes = [];
        foreach ($this->tradeRoutes->findOpenByPlayer($player) as $route) {
            $routes[(string) $route->getBoundShip()->getFleet()?->getId()] = $route;
        }

        return $routes;
    }

    private function isStranded(Fleet $fleet, ?TradeRoute $route, DateTimeImmutable $at): bool
    {
        if ($fleet->getShips()->isEmpty() || $fleet->getShips()->exists(static fn (int|string $key, Ship $ship): bool => $ship->isSalvaging() || $ship->isShuttling())) {
            // T-397: Ein Pendelauftrag wartet auf Vorrat, der Notheimflug würfe seine Fracht ab. Abbrechen geht jederzeit.
            return false;
        }
        $origin = $fleet->getOriginPlanet();
        if ($fleet->isAtOwnPlanet() && $origin === ($route?->getSourcePlanet() ?? $this->homeOf($fleet))) {
            return false;
        }
        if ($route?->getStatus()->isRunning() === true) {
            $wait = $this->processor->waiting($route, $at);
            if ($wait?->reason !== TradeRouteWaitReason::FLEET_AWAY) {
                return $wait?->reason === TradeRouteWaitReason::SUPPLIES;
            }
        } elseif ($fleet->isWaitingAtStopover()) {
            return $this->routes->waitingCause($fleet) !== null;
        }

        return $this->cannotLeave($fleet);
    }

    /** Der Heimatplanet, wenn die Flotte dort liegt: dort ist sie zu Hause, auch ohne Handelsroute. */
    private function homeOf(Fleet $fleet): ?Planet
    {
        return $fleet->getOriginPlanet()?->isHomePlanet() === true ? $fleet->getOriginPlanet() : null;
    }

    private function cannotLeave(Fleet $fleet): bool
    {
        // T-366: Dorthin führt ihr Notheimflug, auch wenn die Route ihre Quelle anderswo hatte.
        if ($fleet->isAtOwnPlanet() && $this->homeOf($fleet) !== null && self::fliesToHomePlanet($fleet)) {
            return false;
        }
        $player = $fleet->getPlayer();
        $port = $fleet->getOrigin();
        if ($port === null || $this->fillsEveryTank($fleet)) {
            return false;
        }
        $leg = $this->planner->nearestOwnPlanet($port, $player, $fleet->getMinSpeed());
        if ($leg === null) {
            return false;
        }
        try {
            $this->tanks->assertCovered($fleet->getShips(), $port, $player, $leg->flight->supplies());
        } catch (FlightOutOfRangeException|InsufficientShipSuppliesException) {
            return true;
        }

        return false;
    }

    /** Billig vorweg: am gut versorgten eigenen Planeten braucht es keinen Weg zu suchen. Reichweite schafft hier das Tanken. */
    private function fillsEveryTank(Fleet $fleet): bool
    {
        $drives = $this->drives->drivesOf($fleet->getPlayer());
        $capacity = 0;
        foreach ($fleet->getShips() as $ship) {
            $capacity += $drives->tankTicks($ship->getType());
        }

        $stock = $this->tanks->stockOf($fleet->getOrigin(), $fleet->getPlayer());

        return $stock !== [] && min($stock) >= $capacity;
    }

    /** T-366: Frisch gebildet oder schon notgeflogen: kein Flug zum nächsten eigenen Planeten, der leer sein kann. */
    private static function fliesToHomePlanet(Fleet $fleet): bool
    {
        return $fleet->getDepartedAt() === null || $fleet->isEmergencyFlight();
    }

    /** Wohin der Notheimflug ginge. NULL: nirgends, sie wartet weiter. */
    private function destinationOf(Fleet $fleet, ?TradeRoute $route): ?Planet
    {
        $source = $route?->getSourcePlanet();
        if ($source?->isOwnedBy($fleet->getPlayer()) === true) {
            return $source;
        }
        if (!self::fliesToHomePlanet($fleet)) {
            return $this->planner->nearestOwnPlanet($fleet->getOrigin(), $fleet->getPlayer(), $fleet->getMinSpeed())?->target;
        }
        foreach ($this->planner->ownPlanets($fleet->getPlayer()) as $planet) {
            if ($planet->isHomePlanet()) {
                return $planet;
            }
        }

        return null;
    }

    private function sendHome(Fleet $fleet, ?TradeRoute $route, DateTimeImmutable $at): void
    {
        $home = $this->destinationOf($fleet, $route);
        // Ohne eigenen Planeten wartet sie weiter.
        if ($home === null) {
            return;
        }
        try {
            $this->routes->flyHomeEmpty($fleet, $home, $at);
        } catch (InterSystemTravelLockedException) {
            return;
        }
        $route?->abandonTrip();
    }
}
