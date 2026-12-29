<?php

declare(strict_types=1);

namespace App\Fleet\ValueObject;

use App\Fleet\Model\Fleet;
use App\Ship\Model\Ship;
use DateTimeImmutable;

/** T-341: Ein geplanter Flug, der noch nicht gestartet ist. So plant eine Handelsroute jeden Abflug nur einmal. */
final readonly class PreparedFlight
{
    /**
     * @param list<Ship> $ships          mit abgerechneter Bergung, siehe `FleetRouteService::settledShips()`
     * @param int        $returnSupplies T-358: siehe `Fleet::getReturnSupplies()`
     * @param int        $supplyCargo    T-358: Vorrat je Rohstoff, der vor dem Start in die Fracht muss, was an Bord ist, zählt
     * @param bool       $refuel         T-358: FALSE: der Abflugplanet gibt nichts ab
     */
    public function __construct(
        public Fleet $fleet,
        public FlightRoute $route,
        public array $ships,
        public DateTimeImmutable $at,
        public int $returnSupplies = 0,
        public int $supplyCargo = 0,
        public bool $refuel = true,
    ) {
    }
}
