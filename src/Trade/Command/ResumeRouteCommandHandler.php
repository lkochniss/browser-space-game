<?php

declare(strict_types=1);

namespace App\Trade\Command;

use App\Common\Interface\CommandHandlerInterface;
use App\Fleet\Service\MoveFleetCommandService;
use App\Ship\Exception\InsufficientShipSuppliesException;
use App\Trade\Exception\InvalidTradeRouteException;
use App\Trade\Exception\TradeRouteNotFoundException;
use App\Trade\Model\TradeRoute;
use App\Trade\Repository\TradeRouteRepository;
use App\Trade\ValueObject\TradeRouteRefusal;
use App\Trade\ValueObject\TradeRouteStatus;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-312: Liegt oder fliegt die Flotte abseits der laufenden Etappe, schickt der `TradeRouteProcessor` sie nach dem Fortsetzen
 * wieder zu deren Ziel. Ein zu weiter Flug wird hier abgelehnt und die Route bleibt pausiert, fehlender Vorrat lässt sie warten.
 */
class ResumeRouteCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private TradeRouteRepository $repo,
        private EntityManagerInterface $em,
        private MoveFleetCommandService $moveFleet,
    ) {
    }

    public function __invoke(ResumeRouteCommand $command): TradeRoute
    {
        $route = $this->repo->find($command->routeId)
            ?? throw new TradeRouteNotFoundException($command->routeId);
        if ($route->getStatus() === TradeRouteStatus::PAUSED) {
            // T-361: Sonst flöge die Flotte zu einem Planeten, an dem sie nichts laden und nichts entladen darf.
            foreach ([$route->getSourcePlanet(), $route->getTargetPlanet()] as $planet) {
                if (!$planet->isOwnedBy($route->getOwner())) {
                    throw new InvalidTradeRouteException(TradeRouteRefusal::PLANET_NOT_OWNED);
                }
            }
            $resend = $this->needsResend($route);
            $route->resume();
            $route->setResendFleet($resend);
            $this->em->flush();
        }

        return $route;
    }

    private function needsResend(TradeRoute $route): bool
    {
        $fleet = $route->getBoundShip()->getFleet();
        if ($fleet === null || $route->isFleetOnCourse($fleet)) {
            return false;
        }
        // Noch unterwegs: geprüft wird erst, wenn sie liegt.
        if ($fleet->isDocked() && $fleet->getRouteDestination() === null) {
            try {
                $this->moveFleet->preview($fleet->getId(), $route->getLegDestination()->getId());
            } catch (InsufficientShipSuppliesException) {
                // Die Route wartet, bis der Vorrat reicht.
            }
        }

        return true;
    }
}
