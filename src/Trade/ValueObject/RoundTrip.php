<?php

declare(strict_types=1);

namespace App\Trade\ValueObject;

use App\Fleet\ValueObject\FlightRoute;

/** T-358: Hinflug einer Handelsroute mit dem Vorrat für den Rückflug. */
final readonly class RoundTrip
{
    /**
     * @param FlightRoute $route          Hinflug, der Rückflugvorrat steht als Reserve darin
     * @param int         $returnSupplies Vorrat je Rohstoff, der am Ziel in Tank und Fracht noch da sein muss
     * @param int         $supplyCargo    Vorrat je Rohstoff, der nicht in den Tank passt und Laderaum belegt
     */
    public function __construct(
        public FlightRoute $route,
        public int $returnSupplies,
        public int $supplyCargo,
    ) {
    }
}
