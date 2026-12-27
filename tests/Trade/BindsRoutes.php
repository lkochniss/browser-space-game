<?php

declare(strict_types=1);

namespace App\Tests\Trade;

use App\Fleet\Model\Fleet;
use App\Fleet\ValueObject\FleetId;
use App\Fleet\ValueObject\FleetStatus;
use App\Planet\Model\Planet;
use App\Ship\Model\Ship;
use App\Trade\Model\TradeRoute;
use App\Trade\ValueObject\RouteGood;
use App\Trade\ValueObject\TradeRouteId;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Route eines Schiffs, das kein Transporter ist, wie in Spielständen von vor T-341. Das Command lehnt sie ab.
 *
 * @property EntityManagerInterface $em
 */
trait BindsRoutes
{
    private function bindRoute(Ship $ship, Planet $source, Planet $target, RouteGood ...$goods): TradeRoute
    {
        $player = $source->getPlayer();
        $fleet = new Fleet(id: FleetId::generate(), player: $player, status: FleetStatus::DOCKED, originPlanet: $source);
        $fleet->attachShip($ship);
        $route = TradeRoute::createFixed(TradeRouteId::generate(), $player, $source, $target, $ship, array_values($goods));
        $this->em->persist($fleet);
        $this->em->persist($route);
        $this->em->flush();

        return $route;
    }
}
