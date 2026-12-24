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
use App\Planet\Exception\PlanetNotFoundException;
use App\Planet\Model\Planet;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Ship\Service\ShipTankService;
use App\Tick\ValueObject\TickLength;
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
 * - T-287: Tanks bis zur Reichweite füllen. Decken Tank und Bestand den Flug nicht, wird abgelehnt.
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

    public function __invoke(FleetId $fleetId, PlanetId $targetPlanetId): Fleet
    {
        [$fleet, $target, $duration, $ticksHome] = $this->plan($fleetId, $targetPlanetId);
        $this->tanks->fillForDeparture(
            $fleet->getShips(),
            $fleet->getOriginPlanet(),
            $fleet->getPlayer(),
            TickLength::ticksFor($duration),
            $ticksHome,
        );

        $now = $this->clock->now();
        $arrival = $now->add(new DateInterval(sprintf('PT%dS', $duration)));

        $fleet->setStatus(FleetStatus::IN_TRANSIT);
        $fleet->setTargetPlanet($target);
        $fleet->setDepartedAt($now);
        $fleet->setArrivedAt($arrival);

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
        [$fleet, , $duration, $ticksHome] = $this->plan($fleetId, $targetPlanetId);
        $this->tanks->assertCovered(
            $fleet->getShips(),
            $fleet->getOriginPlanet(),
            $fleet->getPlayer(),
            TickLength::ticksFor($duration),
            $ticksHome,
        );
    }

    /**
     * @return array{Fleet, Planet, int, int} Flotte, Ziel, Flugdauer in Sekunden, Ticks vom Ziel zum nächsten eigenen Planeten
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
        $duration = $this->planner->durationSeconds($origin, $target, $owner, $speed);

        return [$fleet, $target, $duration, $this->planner->ticksHome($target, $owner, $speed)];
    }
}
