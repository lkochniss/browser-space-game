<?php

declare(strict_types=1);

namespace App\Trade\Command;

use App\Common\Interface\CommandInterface;
use App\Planet\ValueObject\PlanetId;
use App\Player\ValueObject\PlayerId;
use App\Ship\ValueObject\ShipId;
use App\Trade\Model\TradeRoute;
use App\Trade\ValueObject\RouteGood;

/**
 * T-110 Fixed-Route: bidirektional optional, Auto-Loop bis Cancel. T-341: füllt das Ziel bis zur Zielmenge jeder Ware auf.
 *
 * @implements CommandInterface<TradeRoute>
 */
class CreateFixedRouteCommand implements CommandInterface
{
    /**
     * @param list<RouteGood> $outbound 1 bis 3 Waren zum Ziel
     * @param list<RouteGood> $return   bis zu 3 Waren zurück
     */
    public function __construct(
        public PlayerId $playerId,
        public ShipId $shipId,
        public PlanetId $sourcePlanetId,
        public PlanetId $targetPlanetId,
        public array $outbound,
        public array $return = [],
    ) {
    }
}
