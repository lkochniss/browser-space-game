<?php

declare(strict_types=1);

namespace App\Trade\Service;

use App\Trade\Model\TradeRoute;
use App\Trade\ValueObject\TradeRouteLeg;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-110, T-349: Beendet eine Route und löst ihr Schiff aus der dedizierten Fleet (löscht die Fleet, wenn sie nur dieses eine Schiff
 * hatte). Im Flug, am Rand eines Systems (T-333) und auf nicht eigenen Planeten (T-335) bleibt die Fleet bestehen: ohne sie säße das
 * Schiff fest. Speichert nicht selbst.
 */
readonly class EndTradeRouteService
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function end(TradeRoute $route): void
    {
        $route->cancel();

        $ship = $route->getBoundShip();
        $fleet = $ship->getFleet();
        if ($fleet?->isAtOwnPlanet() === true) {
            $fleet->detachShip($ship);
            if ($fleet->getShips()->isEmpty()) {
                $this->em->remove($fleet);
            }
        }
    }

    /** T-349: Eine Route mit Tagesmenge auslaufen lassen: am Start endet sie sofort, sonst kommt das Schiff erst nach Hause. */
    public function phaseOut(TradeRoute $route): void
    {
        if ($route->getCurrentLeg() === TradeRouteLeg::AT_SOURCE && $route->getBoundShip()->getCargo()->isEmpty()) {
            $this->end($route);
        } else {
            $route->setDailyAmount(0);
        }
    }
}
