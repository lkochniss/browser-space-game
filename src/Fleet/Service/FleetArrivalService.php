<?php

declare(strict_types=1);

namespace App\Fleet\Service;

use App\Common\Interface\ClockInterface;
use App\Fleet\Model\Fleet;
use App\Fleet\Repository\FleetRepository;
use App\Fleet\ValueObject\FleetStatus;
use App\Planet\Model\Planet;
use App\Planet\Service\ColonyFlightService;
use App\Resource\Service\StockLedger;
use App\SolarSystem\Model\SolarSystem;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-017 Tick-Service. Materialisiert Ankünfte aller Fleets deren arrivedAt
 * <= now ist.
 *
 * Nicht TickProcessorInterface (ist Planet-zentriert), sondern globaler Service.
 * T-044 Tick-Scheduler ruft das via Cron.
 *
 * Pro angekommener Fleet:
 * - Schiffe: planet = targetPlanet, der Tank verliert den Verbrauch des Flugs (T-287, T-295), T-328: was er nicht deckt, die Fracht der Transporter
 * - Fleet: status = DOCKED, originPlanet = targetPlanet, targetPlanet = null,
 *   departedAt/arrivedAt bleiben für History
 * - T-333: Ziel kann der Rand eines Systems sein, die Schiffe haben dort keinen Planeten
 * - Kolonieflüge (T-294): siehe `ColonyFlightService::arrive()`
 * - T-307: An einem Zwischenstopp fliegt die Flotte weiter, sonst wartet sie und versucht es bei jedem Aufruf erneut
 */
readonly class FleetArrivalService
{
    public function __construct(
        private EntityManagerInterface $em,
        private FleetRepository $fleetRepository,
        private ClockInterface $clock,
        private StockLedger $stock,
        private ColonyFlightService $colonyFlights,
        private FleetRouteService $routes,
    ) {
    }

    /**
     * @param DateTimeImmutable|null $now Stichzeit, ohne Angabe die Spielzeit
     *
     * @return int Zahl der Ankünfte, Zwischenstopps (T-307) zählen nicht
     */
    public function resolveArrivedFleets(?DateTimeImmutable $now = null): int
    {
        $now ??= $this->clock->now();
        $count = 0;

        // Einzeln, früheste zuerst: die nächste Etappe kann vor anderen Ankünften enden (T-307).
        while (($fleet = $this->fleetRepository->findArrivedFleets($now)[0] ?? null) !== null) {
            if ($fleet->isFlyingToStopover() && !$fleet->getShips()->isEmpty()) {
                $at = $fleet->getArrivedAt() ?? $now;
                $this->dock($fleet, $fleet->getTarget(), $at);
                // Abflug zur Ankunftszeit: auch ein großer Zeitsprung verliert nichts.
                $this->routes->continueRoute($fleet, $at);
            } elseif ($fleet->getColonyFlight() !== null) {
                $fleet->endRoute();
                $this->colonyFlights->arrive($fleet, $now);
                ++$count;
            } else {
                $fleet->endRoute();
                $target = $fleet->getTarget();
                if ($target === null) {
                    // Defensiv: ohne target können wir nicht docken. Reset auf origin.
                    $fleet->setStatus(FleetStatus::DOCKED);
                } else {
                    $this->dock($fleet, $target, $now);
                }
                ++$count;
            }
            $this->em->flush();
        }

        foreach ($this->fleetRepository->findWaitingFleets() as $fleet) {
            $this->routes->continueRoute($fleet, $now);
        }
        $this->em->flush();

        return $count;
    }

    private function dock(Fleet $fleet, Planet|SolarSystem|null $port, DateTimeImmutable $at): void
    {
        $this->stock->burnSupplies($fleet->getShips(), $fleet->getUsedSupplies($at));
        foreach ($fleet->getShips() as $ship) {
            $ship->setPlanet($port instanceof Planet ? $port : null);
        }

        $fleet->setStatus(FleetStatus::DOCKED);
        $fleet->setOrigin($port);
        $fleet->setTarget(null);
    }
}
