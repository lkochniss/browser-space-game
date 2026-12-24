<?php

declare(strict_types=1);

namespace App\Fleet\Service;

use App\Common\Interface\ClockInterface;
use App\Fleet\Repository\FleetRepository;
use App\Fleet\ValueObject\FleetStatus;
use App\Planet\Service\ColonyFlightService;
use App\Resource\Service\StockLedger;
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
 * - Schiffe: planet = targetPlanet, der Tank verliert den Verbrauch des Flugs (T-287, T-295)
 * - Fleet: status = DOCKED, originPlanet = targetPlanet, targetPlanet = null,
 *   departedAt/arrivedAt bleiben für History
 * - Kolonieflüge (T-294): siehe `ColonyFlightService::arrive()`
 */
readonly class FleetArrivalService
{
    public function __construct(
        private EntityManagerInterface $em,
        private FleetRepository $fleetRepository,
        private ClockInterface $clock,
        private StockLedger $stock,
        private ColonyFlightService $colonyFlights,
    ) {
    }

    /** @param DateTimeImmutable|null $now Stichzeit, ohne Angabe die Spielzeit */
    public function resolveArrivedFleets(?DateTimeImmutable $now = null): int
    {
        $now ??= $this->clock->now();
        $arrived = $this->fleetRepository->findArrivedFleets($now);

        foreach ($arrived as $fleet) {
            if ($fleet->getColonyFlight() !== null) {
                $this->colonyFlights->arrive($fleet, $now);
                continue;
            }

            $target = $fleet->getTargetPlanet();
            if ($target === null) {
                // Defensiv: ohne target können wir nicht docken. Reset auf origin.
                $fleet->setStatus(FleetStatus::DOCKED);
                continue;
            }

            $used = $fleet->getUsedSupplies($now);
            foreach ($fleet->getShips() as $ship) {
                $this->stock->drainTank($ship, $used);
                $ship->setPlanet($target);
            }

            $fleet->setStatus(FleetStatus::DOCKED);
            $fleet->setOriginPlanet($target);
            $fleet->setTargetPlanet(null);
        }

        if ($arrived !== []) {
            $this->em->flush();
        }

        return count($arrived);
    }
}
