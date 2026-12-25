<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

/**
 * T-315: Alles für die Seite Schiffe und Flotten.
 */
final readonly class FleetOverview
{
    /**
     * @param list<PlanetShips>     $planets
     * @param list<ShipStatus>      $strayShips Schiffe ohne Flotte, die an keinem eigenen Planeten liegen
     * @param list<FleetStatusView> $fleets
     * @param list<FlightTargets>   $targets
     */
    public function __construct(
        public array $planets,
        public array $strayShips,
        public array $fleets,
        public array $targets,
    ) {
    }
}
