<?php

declare(strict_types=1);

namespace App\Fleet\Service;

use App\Common\Interface\ClockInterface;
use App\Fleet\Exception\InterSystemTravelLockedException;
use App\Fleet\Exception\JumpRangeExceededException;
use App\Fleet\Exception\NoFlightToAbortException;
use App\Fleet\Exception\StopoverSuppliesMissingException;
use App\Fleet\Model\Fleet;
use App\Fleet\Repository\FleetRepository;
use App\Fleet\ValueObject\ColonyFlight;
use App\Fleet\ValueObject\FleetId;
use App\Fleet\ValueObject\FleetStatus;
use App\Fleet\ValueObject\FlightRoute;
use App\Planet\Model\Planet;
use App\Player\ValueObject\PlayerId;
use App\Resource\Service\StockLedger;
use App\Ship\Exception\FlightOutOfRangeException;
use App\Ship\Exception\InsufficientShipSuppliesException;
use App\Ship\Service\ShipTankService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use DomainException;

/**
 * T-307: Tanken, Start, Weiterflug und Abbruch entlang einer Route. Speichert nur in `abort()` selbst.
 *
 * An jedem Zwischenstopp wird die Route ab dort neu gesucht: verlorene und neue Planeten und neue Antriebe zählen sofort.
 */
readonly class FleetRouteService
{
    public function __construct(
        private FlightRouter $router,
        private FlightPlanner $planner,
        private ShipTankService $tanks,
        private StockLedger $stock,
        private FleetRepository $fleets,
        private EntityManagerInterface $em,
        private ClockInterface $clock,
    ) {
    }

    /**
     * T-317: Ein Kolonieschiff nimmt auch am Stopp die schnellste versorgte Route. Gibt es keine mehr (Vorrat unterwegs verbraucht),
     * gilt die schnellste, und es wartet wie jede Flotte.
     *
     * @throws InterSystemTravelLockedException
     * @throws JumpRangeExceededException
     * @throws FlightOutOfRangeException
     * @throws InsufficientShipSuppliesException
     */
    public function routeFor(Fleet $fleet, Planet $target, ?bool $oneWay = null): FlightRoute
    {
        $oneWay ??= $fleet->getColonyFlight() !== null;
        if ($oneWay && !$fleet->getShips()->isEmpty()) {
            try {
                return $this->router->suppliedRoute(
                    $fleet->getShips(),
                    $fleet->getOriginPlanet(),
                    $target,
                    $fleet->getPlayer(),
                    $fleet->getMinSpeed(),
                    $fleet->getLastOwnPlanet(),
                    underway: true,
                );
            } catch (StopoverSuppliesMissingException) {
            }
        }

        return $this->router->route(
            $fleet->getShips(),
            $fleet->getOriginPlanet(),
            $target,
            $fleet->getPlayer(),
            $fleet->getMinSpeed(),
            $fleet->getLastOwnPlanet(),
            $oneWay,
        );
    }

    /**
     * Tankt für die erste Etappe und startet. Decken Tank und Bestand sie nicht, ändert sich nichts.
     *
     * @param bool $fullTank vor der letzten Etappe ganz volltanken
     * @param int  $leg      Nummer der Etappe, die jetzt beginnt
     *
     * @throws FlightOutOfRangeException
     * @throws InsufficientShipSuppliesException
     */
    public function launch(Fleet $fleet, FlightRoute $route, DateTimeImmutable $at, bool $fullTank = false, int $leg = 1): void
    {
        $origin = $fleet->getOriginPlanet();
        $flight = $route->first()->flight;
        $this->tanks->fillForDeparture(
            $fleet->getShips(),
            $origin,
            $fleet->getPlayer(),
            $flight->supplies(),
            $route->firstReserve(),
            $route->firstTopUp(),
            $fullTank && count($route->legs) === 1,
            $route->laterCargo,
        );

        $legs = $leg - 1 + count($route->legs);
        if ($legs > 1) {
            $fleet->followRoute($route->destination(), $leg, $legs, $fullTank);
        } else {
            $fleet->endRoute();
        }
        if ($origin?->isOwnedBy($fleet->getPlayer()) === true) {
            $fleet->setLastOwnPlanet($origin);
        }
        $this->takeOff($fleet, $route->first()->target, $flight->seconds, $flight->permillePerFlownTick(), $at);
    }

    /**
     * Die Flotte liegt an einem Zwischenstopp: weiterfliegen oder warten. Ist der Planet verloren gegangen und reicht der Tank nicht
     * weiter, fliegt sie zum nächsten eigenen Planeten und bleibt dort, auch mit leerem Tank: den Halt hat das Spiel gewählt.
     */
    public function continueRoute(Fleet $fleet, DateTimeImmutable $at): void
    {
        $destination = $fleet->getRouteDestination();
        if ($destination === null) {
            return;
        }
        // Unterwegs zerstört: niemand fliegt weiter.
        if ($fleet->getShips()->isEmpty()) {
            $fleet->endRoute();
            if ($fleet->getColonyFlight() !== null) {
                $this->em->remove($fleet);
            }

            return;
        }

        // T-328: Ohne Kolonieschiff gibt es nichts zu gründen, die Begleiter bleiben als normale Flotte am Stopp.
        if ($fleet->getColonyFlight() !== null && $fleet->getColonyShip() === null) {
            $fleet->endRoute();
            $fleet->setColonyFlight(null);

            return;
        }

        try {
            $this->launch($fleet, $this->routeFor($fleet, $destination), $at, $fleet->isRouteFullTank(), $fleet->getRouteLeg() + 1);
        } catch (InterSystemTravelLockedException|JumpRangeExceededException|FlightOutOfRangeException|InsufficientShipSuppliesException) {
            if ($fleet->getOriginPlanet()?->isOwnedBy($fleet->getPlayer()) !== true) {
                $this->retreat($fleet, $at);
            }
        }
    }

    /** Warum die Flotte an ihrem Zwischenstopp wartet. NULL: sie fliegt beim nächsten Tick weiter oder wartet gar nicht. */
    public function waitingReason(Fleet $fleet): ?string
    {
        return $this->waitingCause($fleet)?->getMessage();
    }

    /** T-324: Der Grund aus `waitingReason()` mit seinen Daten. */
    public function waitingCause(Fleet $fleet): ?DomainException
    {
        $destination = $fleet->getRouteDestination();
        if ($destination === null || !$fleet->isWaitingAtStopover()) {
            return null;
        }

        try {
            $route = $this->routeFor($fleet, $destination);
            $this->tanks->assertCovered(
                $fleet->getShips(),
                $fleet->getOriginPlanet(),
                $fleet->getPlayer(),
                $route->first()->flight->supplies(),
                $route->firstReserve(),
                $route->laterCargo,
            );
        } catch (InterSystemTravelLockedException|JumpRangeExceededException|FlightOutOfRangeException|InsufficientShipSuppliesException $e) {
            return $e;
        }

        return null;
    }

    public function abort(PlayerId $playerId, FleetId $fleetId): Fleet
    {
        $fleet = $this->fleets->find($fleetId);
        if ($fleet === null
            || !$fleet->getPlayer()->getId()->equals($playerId)
            || $fleet->getColonyFlight() !== null
            || !$this->endAtNearestOwnPlanet($fleet, $this->clock->now())
        ) {
            throw new NoFlightToAbortException($fleetId);
        }
        $this->em->flush();

        return $fleet;
    }

    /**
     * Beendet die Route: wartend sofort, im Flug am Start oder am Ziel der Etappe, je nachdem, was näher ist.
     *
     * @return bool FALSE ohne Änderung, wenn es keine Route gibt, die Etappe schon vorbei ist oder beide Planeten nicht eigen sind
     */
    public function endAtNearestOwnPlanet(Fleet $fleet, DateTimeImmutable $now): bool
    {
        if ($fleet->getRouteDestination() === null) {
            return false;
        }
        if ($fleet->isWaitingAtStopover()) {
            $fleet->endRoute();

            return true;
        }
        $player = $fleet->getPlayer();
        $canReturn = $fleet->getOriginPlanet()?->isOwnedBy($player) === true;
        $canGoOn = $fleet->getTargetPlanet()?->isOwnedBy($player) === true;
        $remaining = $fleet->getArrivedAt()->getTimestamp() - $now->getTimestamp();
        if ($remaining <= 0 || (!$canReturn && !$canGoOn)) {
            return false;
        }

        $fleet->endRoute();
        $flown = $now->getTimestamp() - $fleet->getDepartedAt()->getTimestamp();
        if (!$canGoOn || ($canReturn && $flown < $remaining)) {
            $this->turnBack($fleet, $now);
        }

        return true;
    }

    /** Der Rückweg zum Start der Etappe dauert so lange wie der Flug bis hierher und klappt auch mit leerem Tank. */
    public function turnBack(Fleet $fleet, DateTimeImmutable $at): void
    {
        $this->stock->burnSupplies($fleet->getShips(), $fleet->getUsedSupplies($at));
        $flown = max(1, $at->getTimestamp() - $fleet->getDepartedAt()->getTimestamp());
        $fleet->setTargetPlanet($fleet->getOriginPlanet());
        $fleet->setDepartedAt($at);
        $fleet->setArrivedAt($at->modify(sprintf('+%d seconds', $flown)));
    }

    private function retreat(Fleet $fleet, DateTimeImmutable $at): void
    {
        $fleet->endRoute();
        $origin = $fleet->getOriginPlanet();
        $leg = $origin === null ? null : $this->planner->nearestOwnPlanet($origin, $fleet->getPlayer(), $fleet->getMinSpeed());
        if ($fleet->getColonyFlight() !== null) {
            $fleet->setColonyFlight($leg === null ? null : ColonyFlight::RETURNING);
        }
        if ($leg !== null) {
            $this->takeOff($fleet, $leg->target, $leg->flight->seconds, $leg->flight->permillePerFlownTick(), $at);
        }
    }

    private function takeOff(Fleet $fleet, Planet $target, int $seconds, int $permille, DateTimeImmutable $at): void
    {
        $fleet->setStatus(FleetStatus::IN_TRANSIT);
        $fleet->setTargetPlanet($target);
        $fleet->setDepartedAt($at);
        $fleet->setArrivedAt($at->modify(sprintf('+%d seconds', $seconds)));
        $fleet->setConsumptionPermille($permille);
        // Schiffe haben während Flug keinen Planet (siehe T-012 Ship.planet nullable)
        foreach ($fleet->getShips() as $ship) {
            $ship->stopSalvage();
            $ship->setPlanet(null);
        }
    }
}
