<?php

declare(strict_types=1);

namespace App\Fleet\Service;

use App\Common\Interface\ClockInterface;
use App\Fleet\Exception\FleetAlreadyInTransitException;
use App\Fleet\Exception\FleetNotFoundException;
use App\Fleet\Exception\SameOriginAndTargetException;
use App\Fleet\Model\Fleet;
use App\Fleet\Repository\FleetRepository;
use App\Fleet\ValueObject\FleetId;
use App\Fleet\ValueObject\FlightRoute;
use App\Planet\Exception\PlanetNotFoundException;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Service\ShipTankService;
use App\SolarSystem\Exception\SolarSystemNotFoundException;
use App\SolarSystem\Repository\SolarSystemRepository;
use App\SolarSystem\ValueObject\SolarSystemId;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-017: Schickt eine Fleet von ihrem origin zum targetPlanet.
 *
 * Effekt:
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
        private FleetRouteService $routes,
        private ShipTankService $tanks,
    ) {
    }

    public function __invoke(FleetId $fleetId, PlanetId|SolarSystemId $targetId, bool $fullTank = false): Fleet
    {
        [$fleet, $route] = $this->plan($fleetId, $targetId);
        $this->routes->launch($fleet, $route, $this->clock->now(), $fullTank);
        // T-307: Ein Kolonieschiff, das an einem Zwischenstopp wartete, fliegt jetzt als normale Flotte.
        $fleet->setColonyFlight(null);

        $this->em->flush();

        return $fleet;
    }

    /** T-307: Stopps, Dauer und Verbrauch. Wirft dieselben Ablehnungen wie der Start, ohne etwas zu ändern. */
    public function preview(FleetId $fleetId, PlanetId|SolarSystemId $targetId): FlightRoute
    {
        [$fleet, $route] = $this->plan($fleetId, $targetId);
        $this->tanks->assertCovered(
            $fleet->getShips(),
            $fleet->getOrigin(),
            $fleet->getPlayer(),
            $route->first()->flight->supplies(),
            $route->firstReserve(),
            $route->laterCargo,
        );

        return $this->tanks->withCargoUse($fleet->getShips(), $fleet->getOrigin(), $fleet->getPlayer(), $route);
    }

    /** T-306: Was der Start dem Abflugplaneten für die Tanks der Flotte nähme, reichte der Bestand. */
    public function tankDemand(FleetId $fleetId, PlanetId|SolarSystemId $targetId, ResourceType $type): int
    {
        [$fleet, $route] = $this->plan($fleetId, $targetId);

        return $this->tanks->demandOf(
            $fleet->getShips(),
            $fleet->getPlayer(),
            $type,
            $route->first()->flight->supplies(),
            $route->firstReserve(),
            $route->firstTopUp(),
        );
    }

    /** @return array{Fleet, FlightRoute} */
    private function plan(FleetId $fleetId, PlanetId|SolarSystemId $targetId): array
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

        // T-307: Von Hand geschickt fliegt auch ein wartendes Kolonieschiff als normale Flotte, mit Heimweg.
        return [$fleet, $this->routes->routeFor($fleet, $target, oneWay: false)];
    }
}
