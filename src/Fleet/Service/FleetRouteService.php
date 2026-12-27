<?php

declare(strict_types=1);

namespace App\Fleet\Service;

use App\Common\Interface\ClockInterface;
use App\Fleet\Exception\InterSystemTravelLockedException;
use App\Fleet\Exception\JumpRangeExceededException;
use App\Fleet\Exception\NoFlightToAbortException;
use App\Fleet\Exception\RouteUnavailableException;
use App\Fleet\Exception\StopoverSuppliesMissingException;
use App\Fleet\Model\Fleet;
use App\Fleet\Repository\FleetRepository;
use App\Fleet\ValueObject\ColonyFlight;
use App\Fleet\ValueObject\FleetId;
use App\Fleet\ValueObject\FleetStatus;
use App\Fleet\ValueObject\FlightRoute;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Resource\Service\StockLedger;
use App\Ship\Exception\FlightOutOfRangeException;
use App\Ship\Exception\InsufficientShipSuppliesException;
use App\Ship\Service\SalvageProcessor;
use App\Ship\Service\ShipTankService;
use App\SolarSystem\Model\SolarSystem;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use DomainException;

/**
 * T-307: Tanken, Start, Weiterflug und Abbruch entlang einer Route. Speichert nur in `abort()` selbst.
 *
 * An jedem Zwischenstopp wird die Route ab dort neu gesucht: verlorene und neue Planeten und neue Antriebe zählen sofort. T-332: Hat
 * der Spieler eine Route gewählt, gilt sie, solange sie geht.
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
        private SalvageProcessor $salvage,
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
    public function routeFor(Fleet $fleet, Planet|SolarSystem $target, ?bool $oneWay = null): FlightRoute
    {
        $oneWay ??= $fleet->getColonyFlight() !== null;
        if ($oneWay && !$fleet->getShips()->isEmpty()) {
            try {
                return $this->suppliedRoute($fleet, $target);
            } catch (StopoverSuppliesMissingException) {
            }
        }

        return $this->router->route(
            $fleet->getShips(),
            $fleet->getOrigin(),
            $target,
            $fleet->getPlayer(),
            $fleet->getMinSpeed(),
            $oneWay,
        );
    }

    /**
     * T-332: Die Route über genau diese Stopps, NULL wenn sie nicht geht oder ein Stopp kein eigener Planet (mehr) ist.
     *
     * @param list<string> $stopIds
     * @param bool         $supplied Jeder Stopp muss heute genug Vorrat haben (Kolonieschiffe)
     */
    private function chosenRoute(Fleet $fleet, Planet|SolarSystem $target, array $stopIds, bool $oneWay, bool $supplied = false): ?FlightRoute
    {
        $stops = $this->ownStops($fleet->getPlayer(), $stopIds);

        return $stops === null ? null : $this->router->via(
            $fleet->getShips(),
            $fleet->getOrigin(),
            $stops,
            $target,
            $fleet->getPlayer(),
            $fleet->getMinSpeed(),
            $oneWay,
            $supplied,
            underway: true,
        );
    }

    /**
     * T-332
     *
     * @param list<string> $stopIds Planeten-IDs
     *
     * @return list<Planet>|null NULL, wenn einer davon dem Spieler nicht gehört
     */
    public function ownStops(Player $player, array $stopIds): ?array
    {
        $own = [];
        foreach ($this->planner->ownPlanets($player) as $planet) {
            $own[(string) $planet->getId()] = $planet;
        }
        $stops = [];
        foreach ($stopIds as $id) {
            if (!isset($own[$id])) {
                return null;
            }
            $stops[] = $own[$id];
        }

        return $stops;
    }

    /**
     * T-332: Eine beim Start gewählte Route für einen normalen Flug.
     *
     * @param list<string> $stopIds
     *
     * @throws RouteUnavailableException
     */
    public function chosenRouteFor(Fleet $fleet, Planet|SolarSystem $target, array $stopIds): FlightRoute
    {
        return $this->chosenRoute($fleet, $target, $stopIds, oneWay: false) ?? throw new RouteUnavailableException();
    }

    /**
     * T-332: Die Route ab dem Zwischenstopp, an dem die Flotte liegt: die gewählte, solange sie geht. Fehlt einem Kolonieschiff
     * unterwegs Vorrat, nimmt es eine andere versorgte Route. Gibt es keine, bleibt es bei der gewählten und wartet.
     *
     * @return array{FlightRoute, bool} Route und ob es die gewählte ist
     *
     * @throws InterSystemTravelLockedException
     * @throws JumpRangeExceededException
     * @throws FlightOutOfRangeException
     * @throws InsufficientShipSuppliesException
     */
    private function nextRoute(Fleet $fleet, Planet|SolarSystem $destination): array
    {
        $stopIds = $fleet->getRouteStops();
        if ($stopIds !== null) {
            $isColonyFlight = $fleet->getColonyFlight() !== null;
            $chosen = $this->chosenRoute($fleet, $destination, $stopIds, $isColonyFlight, supplied: $isColonyFlight);
            if ($chosen === null && $isColonyFlight && !$this->hasSuppliedRoute($fleet, $destination)) {
                $chosen = $this->chosenRoute($fleet, $destination, $stopIds, oneWay: true);
            }
            if ($chosen !== null) {
                return [$chosen, true];
            }
        }

        return [$this->routeFor($fleet, $destination), false];
    }

    private function hasSuppliedRoute(Fleet $fleet, Planet|SolarSystem $destination): bool
    {
        try {
            $this->suppliedRoute($fleet, $destination);
        } catch (StopoverSuppliesMissingException|InterSystemTravelLockedException|JumpRangeExceededException|FlightOutOfRangeException|InsufficientShipSuppliesException) {
            return false;
        }

        return true;
    }

    /** @throws StopoverSuppliesMissingException */
    private function suppliedRoute(Fleet $fleet, Planet|SolarSystem $target): FlightRoute
    {
        return $this->router->suppliedRoute(
            $fleet->getShips(),
            $fleet->getOrigin(),
            $target,
            $fleet->getPlayer(),
            $fleet->getMinSpeed(),
            underway: true,
        );
    }

    /**
     * Tankt für die erste Etappe und startet. Decken Tank und Bestand sie nicht, ändert sich nichts.
     *
     * @param bool $fullTank vor der letzten Etappe ganz volltanken
     * @param int  $leg      Nummer der Etappe, die jetzt beginnt
     * @param bool $chosen   T-332: der Spieler hat die Route gewählt, ihre Stopps gelten auch beim Weiterflug
     *
     * @throws FlightOutOfRangeException
     * @throws InsufficientShipSuppliesException
     */
    public function launch(Fleet $fleet, FlightRoute $route, DateTimeImmutable $at, bool $fullTank = false, int $leg = 1, bool $chosen = false): void
    {
        $origin = $fleet->getOrigin();
        $flight = $route->first()->flight;
        // T-342: Vor dem Tanken, die Abrechnung verbraucht Vorrat und füllt die Fracht.
        $this->settleSalvage($fleet, $at);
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

        if ($leg === 1) {
            $fleet->setRouteChanged(false);
        }
        $legs = $leg - 1 + count($route->legs);
        if ($legs > 1) {
            $fleet->followRoute($route->destination(), $leg, $legs, $fullTank, $chosen ? array_slice($route->stopIds(), 1) : null);
        } else {
            $fleet->endRoute();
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
            $hadChoice = $fleet->getRouteStops() !== null;
            [$route, $isChosen] = $this->nextRoute($fleet, $destination);
            $this->launch($fleet, $route, $at, $fleet->isRouteFullTank(), $fleet->getRouteLeg() + 1, $isChosen);
            if ($hadChoice && !$isChosen) {
                $fleet->setRouteChanged(true);
            }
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
            [$route] = $this->nextRoute($fleet, $destination);
            $this->tanks->assertCovered(
                $fleet->getShips(),
                $fleet->getOrigin(),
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
            || !($this->endAtNearestOwnPlanet($fleet, $this->clock->now()) || $this->leaveRim($fleet, $this->clock->now()))
        ) {
            throw new NoFlightToAbortException($fleetId);
        }
        $this->em->flush();

        return $fleet;
    }

    /**
     * T-333: Ob `leaveRim()` etwas täte: die Flotte liegt an einem Rand oder ist ohne Route zu einem oder von einem unterwegs.
     * Von einem fremden oder freien Planeten aus geht keine Umkehr: dort könnte der Vorrat nicht mehr bis nach Hause reichen. Am Rand
     * angekommen, geht sie wieder.
     */
    public function canLeaveRim(Fleet $fleet, DateTimeImmutable $now): bool
    {
        if ($fleet->getColonyFlight() !== null || $fleet->getRouteDestination() !== null || $fleet->getShips()->isEmpty()) {
            return false;
        }
        if ($fleet->isDocked()) {
            return $fleet->isAtRim();
        }
        $origin = $fleet->getOrigin();

        return ($origin instanceof SolarSystem || $fleet->getTarget() instanceof SolarSystem)
            && $origin !== $fleet->getTarget()
            && $fleet->getArrivedAt() > $now
            && ($origin instanceof SolarSystem || $origin?->isOwnedBy($fleet->getPlayer()) === true);
    }

    /**
     * T-333: Vom Rand zum nächsten eigenen Planeten, im Flug zurück zum Start. Beides klappt auch mit leerem Tank, sonst säße eine
     * Flotte nach einem Abbruch am Rand fest: dort gibt es weder Vorrat noch lässt sie sich auflösen.
     */
    private function leaveRim(Fleet $fleet, DateTimeImmutable $now): bool
    {
        if (!$this->canLeaveRim($fleet, $now)) {
            return false;
        }
        if ($fleet->isInTransit()) {
            $this->turnBack($fleet, $now);

            return true;
        }
        $leg = $this->planner->nearestOwnPlanet($fleet->getOrigin(), $fleet->getPlayer(), $fleet->getMinSpeed());
        if ($leg === null) {
            return false;
        }
        $fleet->setRouteChanged(false);
        $this->takeOff($fleet, $leg->target, $leg->flight->seconds, $leg->flight->permillePerFlownTick(), $now);

        return true;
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
        $fleet->setTarget($fleet->getOrigin());
        $fleet->setDepartedAt($at);
        $fleet->setArrivedAt($at->modify(sprintf('+%d seconds', $flown)));
    }

    private function retreat(Fleet $fleet, DateTimeImmutable $at): void
    {
        if ($fleet->getRouteStops() !== null) {
            $fleet->setRouteChanged(true);
        }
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

    private function takeOff(Fleet $fleet, Planet|SolarSystem $target, int $seconds, int $permille, DateTimeImmutable $at): void
    {
        $fleet->setStatus(FleetStatus::IN_TRANSIT);
        $fleet->setTarget($target);
        $fleet->setDepartedAt($at);
        $fleet->setArrivedAt($at->modify(sprintf('+%d seconds', $seconds)));
        $fleet->setConsumptionPermille($permille);
        // T-342: Auch der Rückzug rechnet ab, solange die Schiffe noch liegen.
        $this->settleSalvage($fleet, $at);
        // Schiffe haben während Flug keinen Planet (siehe T-012 Ship.planet nullable)
        foreach ($fleet->getShips() as $ship) {
            $ship->stopSalvage();
            $ship->setPlanet(null);
        }
    }

    /** Ohne Sperre und Neuladen: im Welt-Tick hält die Transaktion beides schon, die Kommandos rechnen vorher selbst ab. */
    private function settleSalvage(Fleet $fleet, DateTimeImmutable $at): void
    {
        foreach ($fleet->getShips() as $ship) {
            if ($ship->isSalvaging()) {
                $this->salvage->settle($ship, $at);
            }
        }
    }
}
