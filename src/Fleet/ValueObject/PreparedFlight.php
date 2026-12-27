<?php

declare(strict_types=1);

namespace App\Fleet\ValueObject;

use App\Fleet\Model\Fleet;
use App\Ship\Model\Ship;
use DateTimeImmutable;

/** T-341: Ein geplanter Flug, der noch nicht gestartet ist. So plant eine Handelsroute jeden Abflug nur einmal. */
final readonly class PreparedFlight
{
    /** @param list<Ship> $ships mit abgerechneter Bergung, siehe `FleetRouteService::settledShips()` */
    public function __construct(
        public Fleet $fleet,
        public FlightRoute $route,
        public array $ships,
        public DateTimeImmutable $at,
    ) {
    }
}
