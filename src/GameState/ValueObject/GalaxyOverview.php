<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

/**
 * T-316: Alles für die Galaxieseite.
 */
final readonly class GalaxyOverview
{
    /**
     * @param list<GalaxySystem>    $systems        entdeckte Systeme, das nächste zur Heimat zuerst
     * @param int                   $unknownSystems wie viele noch nicht entdeckt sind
     * @param list<ShipStatus>      $readyShips     fertige Kolonieschiffe an eigenen Planeten
     * @param list<ShipStatus>      $otherShips     Kolonieschiffe, die gerade nicht starten können
     * @param list<FleetStatusView> $flights        Kolonieflüge, auch auf dem Rückweg
     * @param list<FlightTargets>   $targets        freie Planeten der entdeckten Systeme
     * @param list<ShipStatus>      $escorts        T-328: Transporter, die an den Planeten der $readyShips als Begleiter bereitliegen
     */
    public function __construct(
        public array $systems,
        public int $unknownSystems,
        public array $readyShips,
        public array $otherShips,
        public array $flights,
        public array $targets,
        public array $escorts,
    ) {
    }
}
