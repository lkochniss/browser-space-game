<?php

declare(strict_types=1);

namespace App\Trade\Command;

use App\Common\Interface\CommandHandlerInterface;
use App\Trade\Exception\TradeRouteNotFoundException;
use App\Trade\Model\TradeRoute;
use App\Trade\Repository\TradeRouteRepository;
use App\Trade\Service\EndTradeRouteService;
use Doctrine\ORM\EntityManagerInterface;

/** T-110 Cancel: markiert die Route als CANCELLED und gibt das Schiff frei, siehe `EndTradeRouteService`. */
class CancelRouteCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private TradeRouteRepository $repo,
        private EntityManagerInterface $em,
        private EndTradeRouteService $ending,
    ) {
    }

    public function __invoke(CancelRouteCommand $command): TradeRoute
    {
        $route = $this->repo->find($command->routeId)
            ?? throw new TradeRouteNotFoundException($command->routeId);

        $this->ending->end($route);
        $this->em->flush();

        return $route;
    }
}
