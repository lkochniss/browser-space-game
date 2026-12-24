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
use App\Fleet\ValueObject\FleetStatus;
use App\Fleet\ValueObject\FlightPlan;
use App\Planet\Exception\PlanetNotFoundException;
use App\Planet\Model\Planet;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Service\ShipTankService;
use DateInterval;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-017: Schickt eine Fleet von ihrem origin zum targetPlanet.
 *
 * Effekt:
 * - status: DOCKED → IN_TRANSIT
 * - departedAt = now, arrivedAt = now + duration
 * - duration via FlightPlanner
 * - alle Schiffe der Fleet: planet=null (während Flug), eine laufende Bergung endet
 * - T-287, T-306: Tanks für Flug und Rückweg füllen, auf Wunsch ganz. Decken Tank und Bestand den Flug nicht, wird abgelehnt.
 *   T-295: ebenso, wenn das Ziel außerhalb der Sprungweite liegt.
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
        private ClockInterface $clock,
        private FlightPlanner $planner,
        private ShipTankService $tanks,
    ) {
    }

    public function __invoke(FleetId $fleetId, PlanetId $targetPlanetId, bool $fullTank = false): Fleet
    {
        [$fleet, $target, $flight, $suppliesHome, $wayBack] = $this->plan($fleetId, $targetPlanetId);
        $this->tanks->fillForDeparture(
            $fleet->getShips(),
            $fleet->getOriginPlanet(),
            $fleet->getPlayer(),
            $flight->supplies(),
            $suppliesHome,
            $wayBack,
            $fullTank,
        );

        $now = $this->clock->now();
        $arrival = $now->add(new DateInterval(sprintf('PT%dS', $flight->seconds)));

        $fleet->setStatus(FleetStatus::IN_TRANSIT);
        $fleet->setTargetPlanet($target);
        $fleet->setDepartedAt($now);
        $fleet->setArrivedAt($arrival);
        $fleet->setConsumptionPermille($flight->permillePerFlownTick());
        if ($fleet->getOriginPlanet()?->isOwnedBy($fleet->getPlayer()) === true) {
            $fleet->setLastOwnPlanet($fleet->getOriginPlanet());
        }

        // Schiffe haben während Flug keinen Planet (siehe T-012 Ship.planet nullable)
        foreach ($fleet->getShips() as $ship) {
            $ship->stopSalvage();
            $ship->setPlanet(null);
        }

        $this->em->flush();

        return $fleet;
    }

    /**
     * T-287: Wirft dieselben Ablehnungen wie der Start, ohne etwas zu ändern.
     */
    public function assertCanDepart(FleetId $fleetId, PlanetId $targetPlanetId): void
    {
        [$fleet, , $flight, $suppliesHome] = $this->plan($fleetId, $targetPlanetId);
        $this->tanks->assertCovered(
            $fleet->getShips(),
            $fleet->getOriginPlanet(),
            $fleet->getPlayer(),
            $flight->supplies(),
            $suppliesHome,
        );
    }

    /** T-306: Was der Start dem Abflugplaneten für die Tanks der Flotte nähme, reichte der Bestand. */
    public function tankDemand(FleetId $fleetId, PlanetId $targetPlanetId, ResourceType $type): int
    {
        [$fleet, , $flight, $suppliesHome, $wayBack] = $this->plan($fleetId, $targetPlanetId);

        return $this->tanks->demandOf($fleet->getShips(), $fleet->getPlayer(), $type, $flight->supplies(), $suppliesHome, $wayBack);
    }

    /**
     * @return array{Fleet, Planet, FlightPlan, int, int} Flotte, Ziel, Flug, Verbrauch vom Ziel zum nächsten eigenen Planeten und zum Abflugort, falls er eigen ist
     */
    private function plan(FleetId $fleetId, PlanetId $targetPlanetId): array
    {
        $fleet = $this->fleetRepository->find($fleetId);
        if ($fleet === null) {
            throw new FleetNotFoundException($fleetId);
        }

        if ($fleet->isInTransit()) {
            throw new FleetAlreadyInTransitException($fleetId);
        }

        $target = $this->planetRepository->find($targetPlanetId);
        if ($target === null) {
            throw new PlanetNotFoundException($targetPlanetId);
        }

        $origin = $fleet->getOriginPlanet();
        if ($origin !== null && $origin->getId()->equals($targetPlanetId)) {
            throw new SameOriginAndTargetException($targetPlanetId);
        }

        $owner = $fleet->getPlayer();
        $speed = $fleet->getMinSpeed();
        $flight = $this->planner->flight($origin, $target, $owner, $speed);
        $this->planner->assertInJumpRange($origin, $target, $owner, $fleet->getLastOwnPlanet());

        $wayBack = $origin?->isOwnedBy($owner) === true
            ? $this->planner->flight($target, $origin, $owner, $speed)->supplies()
            : 0;

        return [$fleet, $target, $flight, $this->planner->suppliesHome($target, $owner, $speed), $wayBack];
    }
}
