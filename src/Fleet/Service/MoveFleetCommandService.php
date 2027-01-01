<?php

declare(strict_types=1);

namespace App\Fleet\Service;

use App\Common\Interface\ClockInterface;
use App\Discovery\Service\SystemExplorationService;
use App\Fleet\Exception\FleetAlreadyInTransitException;
use App\Fleet\Exception\FleetNotFoundException;
use App\Fleet\Exception\SameOriginAndTargetException;
use App\Fleet\Exception\StopoverSuppliesMissingException;
use App\Fleet\Model\Fleet;
use App\Fleet\Repository\FleetRepository;
use App\Fleet\ValueObject\FleetId;
use App\Fleet\ValueObject\FlightRoute;
use App\Fleet\ValueObject\PreparedFlight;
use App\Planet\Exception\PlanetNotFoundException;
use App\Planet\Model\Planet;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Exception\FlightOutOfRangeException;
use App\Ship\Exception\InsufficientShipSuppliesException;
use App\Ship\Exception\ShipUnderRepairException;
use App\Ship\Model\Ship;
use App\Ship\Service\SalvageSettlement;
use App\Ship\Service\ShipTankService;
use App\SolarSystem\Exception\SolarSystemNotFoundException;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\Repository\SolarSystemRepository;
use App\SolarSystem\ValueObject\SolarSystemId;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-017: Schickt eine Fleet von ihrem origin zum targetPlanet.
 *
 * Effekt:
 * - T-363: nur in erkundete Systeme (`SystemExplorationService`)
 * - status: DOCKED → IN_TRANSIT
 * - departedAt = now, arrivedAt = now + duration
 * - Dauer via FlightPlanner, T-307: Route via FlightRouter, notfalls über eigene Planeten
 * - alle Schiffe der Fleet: planet=null (während Flug), eine laufende Bergung endet
 * - T-287, T-306: Tanks für Flug und Rückweg füllen, auf Wunsch ganz. Decken Tank und Bestand den Flug nicht, wird abgelehnt.
 *   T-295, T-333: ebenso, wenn kein Weg aus Sprüngen in Sprungweite zum Ziel führt.
 *   Ist das Ziel kein eigener Planet, zählt der Heimweg mit: dort gibt es keinen Nachschub
 *
 * FleetArrivalService (Tick) materialisiert die Ankunft.
 */
readonly class MoveFleetCommandService
{
    public function __construct(
        private EntityManagerInterface $em,
        private FleetRepository $fleetRepository,
        private PlanetRepository $planetRepository,
        private SolarSystemRepository $systems,
        private ClockInterface $clock,
        private SalvageSettlement $settlement,
        private FleetRouteService $routes,
        private FlightRouter $router,
        private ShipTankService $tanks,
        private SystemExplorationService $exploration,
    ) {
    }

    /**
     * @param list<PlanetId>|null    $stops T-332: gewählte Stopps, siehe `MoveFleetCommand`
     * @param DateTimeImmutable|null $now   T-290: Abflugzeit, im Welt-Tick dessen Zeit. Ohne Angabe die Spielzeit
     */
    public function __invoke(FleetId $fleetId, PlanetId|SolarSystemId $targetId, bool $fullTank = false, ?array $stops = null, ?DateTimeImmutable $now = null): Fleet
    {
        $now ??= $this->clock->now();
        [$fleet, $route, $ships] = $this->plan($fleetId, $targetId, $now, $stops);
        // T-342: Eine laufende Bergung wird vor dem Abflug gutgeschrieben. Erst prüfen: eine Ablehnung soll nichts abrechnen.
        if ($fleet->getShips()->exists(static fn (int|string $key, Ship $ship): bool => $ship->isSalvaging())) {
            $this->assertCanStart($fleet, $ships, $route);
            $this->settlement->settle($fleet->getShips(), $now);
            // Neu geladen: ein anderer Prozess kann inzwischen gebucht haben.
            [$fleet, $route] = $this->plan($fleetId, $targetId, $now, $stops);
        }
        $this->routes->launch($fleet, $route, $now, $fullTank, chosen: $stops !== null);
        // T-307: Ein Kolonieschiff, das an einem Zwischenstopp wartete, fliegt jetzt als normale Flotte.
        $fleet->setColonyFlight(null);

        $this->em->flush();

        return $fleet;
    }

    /** T-307: Stopps, Dauer und Verbrauch. Wirft dieselben Ablehnungen wie der Start, ohne etwas zu ändern. */
    public function preview(FleetId $fleetId, PlanetId|SolarSystemId $targetId, ?DateTimeImmutable $now = null): FlightRoute
    {
        [$fleet, $route, $ships] = $this->plan($fleetId, $targetId, $now ?? $this->clock->now());
        $this->assertCanStart($fleet, $ships, $route);

        return $this->tanks->withSupplyUse($ships, $fleet->getOrigin(), $fleet->getPlayer(), $route);
    }

    /**
     * T-332: Die Routen zur Wahl, die schnellste zuerst. Wirft dieselben Ablehnungen wie der Start ohne Wahl, ohne etwas zu ändern.
     *
     * @return non-empty-list<FlightRoute>
     */
    public function suggestions(FleetId $fleetId, PlanetId|SolarSystemId $targetId): array
    {
        [$fleet, $target] = $this->find($fleetId, $targetId);
        $ships = $this->routes->settledShips($fleet, $this->clock->now());
        $routes = $this->router->suggestions($ships, $fleet->getOrigin(), $target, $fleet->getPlayer(), $fleet->getMinSpeed());
        $this->assertCanStart($fleet, $ships, $routes[0]);

        return array_values(array_filter($routes, function (FlightRoute $route) use ($fleet, $ships): bool {
            try {
                $this->assertCanStart($fleet, $ships, $route);
            } catch (FlightOutOfRangeException|InsufficientShipSuppliesException) {
                return false;
            }

            return true;
        }));
    }

    /**
     * @param list<Ship> $ships aus `FleetRouteService::settledShips()`
     *
     * @throws FlightOutOfRangeException
     * @throws InsufficientShipSuppliesException
     */
    private function assertCanStart(Fleet $fleet, array $ships, FlightRoute $route, bool $refuel = true): void
    {
        try {
            $this->tanks->assertCovered(
                $ships,
                $refuel ? $fleet->getOrigin() : null,
                $fleet->getPlayer(),
                $route->first()->flight->supplies(),
                $route->firstReserve(),
                $route->laterCargo,
            );
        } catch (FlightOutOfRangeException|InsufficientShipSuppliesException $e) {
            throw self::isOwnTarget($fleet, $route) ? $e->forOwnTarget() : $e;
        }
    }

    private static function isOwnTarget(Fleet $fleet, FlightRoute $route): bool
    {
        $target = $route->destination();

        return $target instanceof Planet && $target->isOwnedBy($fleet->getPlayer());
    }

    /**
     * T-341: Plant einen Flug einer Handelsroute, ohne etwas zu ändern. Ob der Vorrat reicht, prüft `assertReady()`. Danach darf der Aufrufer Fracht
     * laden, solange er dem Planeten `tankDemand()` lässt, und mit `launch()` starten.
     *
     * @param bool $refuel T-358: FALSE: der Abflugplanet gibt nichts ab, es zählt nur, was an Bord ist
     *
     * @throws StopoverSuppliesMissingException T-379: nur über einen Stopp, der den nötigen Vorrat weder hat noch herstellt
     */
    public function planFlight(FleetId $fleetId, PlanetId $targetId, DateTimeImmutable $now, bool $refuel = true): PreparedFlight
    {
        [$fleet, $target] = $this->find($fleetId, $targetId);
        $ships = $this->routes->settledShips($fleet, $now);
        if (!$refuel) {
            try {
                return new PreparedFlight($fleet, $this->routes->tradeRouteFor($fleet, $ships, $target, $now, refuel: false), $ships, $now, refuel: false);
            } catch (FlightOutOfRangeException|InsufficientShipSuppliesException) {
                // Ginge es mit vollem Tank, fehlt nur Vorrat: das meldet `assertReady()`. Sonst wirft die Planung unten den Grund.
            }
        }

        return new PreparedFlight($fleet, $this->routes->tradeRouteFor($fleet, $ships, $target, $now), $ships, $now, refuel: $refuel);
    }

    /**
     * @throws FlightOutOfRangeException
     * @throws InsufficientShipSuppliesException
     */
    public function assertReady(PreparedFlight $flight): void
    {
        if ($flight->returnSupplies > 0) {
            try {
                $this->tanks->assertRoundTripStocked($flight->fleet->getOrigin(), $flight->fleet->getPlayer(), $flight->ships, $flight->route, $flight->supplyCargo);
            } catch (InsufficientShipSuppliesException $e) {
                throw self::isOwnTarget($flight->fleet, $flight->route) ? $e->forOwnTarget() : $e;
            }

            return;
        }
        $this->assertCanStart($flight->fleet, $flight->ships, $flight->route, $flight->refuel);
    }

    /** T-341: Startet ohne neue Planung. Speichert nicht selbst. */
    public function launch(PreparedFlight $flight): void
    {
        $this->routes->launch($flight->fleet, $flight->route, $flight->at, returnSupplies: $flight->returnSupplies, refuel: $flight->refuel);
        $flight->fleet->setColonyFlight(null);
    }

    /** T-306: Was der Start dem Abflugplaneten für die Tanks der Flotte nähme, reichte der Bestand. */
    public function tankDemand(PreparedFlight $flight, ResourceType $type): int
    {
        if (!$flight->refuel) {
            return 0;
        }

        return $this->tanks->demandOf(
            $flight->ships,
            $flight->fleet->getPlayer(),
            $type,
            $flight->route->first()->flight->supplies(),
            $flight->route->firstReserve(),
            $flight->route->firstTopUp(),
        );
    }

    /**
     * @param list<PlanetId>|null $stops
     *
     * @return array{Fleet, FlightRoute, list<Ship>} T-342: die Schiffe mit abgerechneter Bergung, wie der Start sie vorfindet
     */
    private function plan(FleetId $fleetId, PlanetId|SolarSystemId $targetId, DateTimeImmutable $now, ?array $stops = null): array
    {
        [$fleet, $target] = $this->find($fleetId, $targetId);
        $ships = $this->routes->settledShips($fleet, $now);

        // T-307: Von Hand geschickt fliegt auch ein wartendes Kolonieschiff als normale Flotte, mit Heimweg.
        return [$fleet, $stops === null
            ? $this->routes->routeFor($fleet, $ships, $target, oneWay: false)
            : $this->routes->chosenRouteFor($fleet, $ships, $target, array_map(strval(...), $stops)), $ships];
    }

    /** @return array{Fleet, Planet|SolarSystem} */
    private function find(FleetId $fleetId, PlanetId|SolarSystemId $targetId): array
    {
        $fleet = $this->fleetRepository->find($fleetId);
        if ($fleet === null) {
            throw new FleetNotFoundException($fleetId);
        }

        if ($fleet->isInTransit()) {
            throw new FleetAlreadyInTransitException($fleetId);
        }

        // T-333: Ein System als Ziel steht für seinen Rand.
        $target = $targetId instanceof PlanetId
            ? $this->planetRepository->find($targetId) ?? throw new PlanetNotFoundException($targetId)
            : $this->systems->find($targetId) ?? throw new SolarSystemNotFoundException($targetId);

        $origin = $fleet->getOrigin();
        if ($origin === $target) {
            throw new SameOriginAndTargetException($targetId);
        }

        $this->exploration->assertExplored($fleet->getPlayer(), $target);

        // T-392: Gilt für Start, Vorschau und Routenwahl.
        foreach ($fleet->getShips() as $ship) {
            if ($ship->isUnderRepair($this->clock->now())) {
                throw new ShipUnderRepairException($ship->getId());
            }
        }

        return [$fleet, $target];
    }
}
