<?php

declare(strict_types=1);

namespace App\Controller;

use App\Common\Interface\CommandBusInterface;
use App\Common\Service\CsrfTokens;
use App\Common\Service\DiscardChanges;
use App\Demo\EventListener\LogWebAction;
use App\Demo\Service\DemoSession;
use App\GameState\Service\RefusalText;
use App\GameState\Service\TradeOverviewService;
use App\GameState\ValueObject\ObjectLabel;
use App\Planet\Model\Planet;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Resource\Service\StockLedger;
use App\Ship\Model\Ship;
use App\Ship\Repository\ShipRepository;
use App\Trade\Command\CancelRouteCommand;
use App\Trade\Command\CreateFixedRouteCommand;
use App\Trade\Command\PauseRouteCommand;
use App\Trade\Command\ResumeRouteCommand;
use App\Trade\Model\TradeRoute;
use App\Trade\Repository\TradeRouteRepository;
use App\Trade\ValueObject\TradeRouteId;
use Closure;
use DomainException;
use Ramsey\Uuid\Uuid;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Throwable;

/**
 * T-341: Handelsrouten anlegen, ansehen, pausieren, fortsetzen und beenden. Fremde und unbekannte IDs ergeben 404.
 */
final class TradeController extends AbstractController
{
    public function __construct(
        private readonly DemoSession $demoSession,
        private readonly CommandBusInterface $bus,
        private readonly CsrfTokens $csrfTokens,
        private readonly DiscardChanges $discardChanges,
        private readonly RefusalText $refusals,
        private readonly TradeOverviewService $overview,
        private readonly TradeRouteRepository $routes,
        private readonly ShipRepository $ships,
        private readonly PlanetRepository $planets,
        private readonly StockLedger $stock,
    ) {
    }

    #[Route('/trade', name: 'trade', methods: ['GET'])]
    public function index(Request $request): Response
    {
        return $this->page($this->demoSession->getOrCreatePlayer(), $request->query->getString('source'));
    }

    #[Route('/trade', name: 'trade_create', methods: ['POST'])]
    public function create(Request $request): Response
    {
        $player = $this->player($request);
        $source = $this->ownPlanet($player, $request->request->getString('source'));
        $target = $this->ownPlanet($player, $request->request->getString('target'));
        $ship = $this->ownShip($player, $request->request->getString('ship'));
        $outbound = RouteGoodsInput::fromRequest($request, 'outbound');
        $return = RouteGoodsInput::fromRequest($request, 'return');

        $error = $this->attempt(function () use ($player, $source, $target, $ship, $outbound, $return): string {
            $this->bus->dispatch(new CreateFixedRouteCommand(
                $player->getId(),
                $ship->getId(),
                $source->getId(),
                $target->getId(),
                $outbound->goods(),
                $return->goods(),
            ));

            return sprintf('Handelsroute von %s nach %s angelegt. Das Schiff startet mit dem nächsten Tick, sobald etwas zu laden ist.', ObjectLabel::planet($source), ObjectLabel::planet($target));
        });
        if ($error === null) {
            return $this->toPage();
        }

        // T-207: Diese Ablehnung steht auf der Seite statt in den Meldungen.
        $request->attributes->set(LogWebAction::REFUSAL, $error);

        // Nach dem Verwerfen sind die geladenen Entities nicht mehr verwaltet.
        return $this->page($this->currentPlayer(), (string) $source->getId(), [
            'error' => $error,
            'target' => (string) $target->getId(),
            'ship' => (string) $ship->getId(),
            'outbound' => $outbound->rows,
            'return' => $return->rows,
        ]);
    }

    #[Route('/trade/{routeId}/pause', name: 'trade_pause', requirements: ['routeId' => Requirement::UUID], methods: ['POST'])]
    public function pause(Request $request, string $routeId): Response
    {
        return $this->change($request, $routeId, function (TradeRoute $route): string {
            $this->bus->dispatch(new PauseRouteCommand($route->getId()));

            return 'Handelsroute pausiert. Ein laufender Flug geht noch bis zu seinem Ziel.';
        });
    }

    #[Route('/trade/{routeId}/resume', name: 'trade_resume', requirements: ['routeId' => Requirement::UUID], methods: ['POST'])]
    public function resume(Request $request, string $routeId): Response
    {
        return $this->change($request, $routeId, function (TradeRoute $route): string {
            $this->bus->dispatch(new ResumeRouteCommand($route->getId()));

            return 'Handelsroute fortgesetzt.';
        });
    }

    #[Route('/trade/{routeId}/cancel', name: 'trade_cancel', requirements: ['routeId' => Requirement::UUID], methods: ['POST'])]
    public function cancel(Request $request, string $routeId): Response
    {
        return $this->change($request, $routeId, function (TradeRoute $route): string {
            $ship = $this->bus->dispatch(new CancelRouteCommand($route->getId()))->getBoundShip();

            return $ship->getFleet() === null
                ? sprintf('Handelsroute beendet. %s ist wieder frei.', ObjectLabel::ship($ship))
                : sprintf('Handelsroute beendet. %s bleibt in %s, bis du sie auf einem deiner Planeten auflöst.', ObjectLabel::ship($ship), ObjectLabel::fleet($ship->getFleet()));
        });
    }

    /** @param Closure(TradeRoute): string $action führt das Command aus und liefert die Erfolgsmeldung */
    private function change(Request $request, string $routeId, Closure $action): Response
    {
        $player = $this->player($request);
        $route = $this->routes->find(new TradeRouteId($routeId));
        if ($route?->getOwner()->getId()->equals($player->getId()) !== true) {
            throw $this->createNotFoundException('Handelsroute nicht gefunden.');
        }
        $error = $this->attempt(static fn (): string => $action($route));
        if ($error !== null) {
            $this->addFlash('error', $error);
        }

        return $this->toPage();
    }

    /**
     * @param Closure(): string $action
     *
     * @return string|null der Grund, wenn sie abgelehnt wurde
     */
    private function attempt(Closure $action): ?string
    {
        try {
            $this->addFlash('success', $action());

            return null;
        } catch (DomainException $e) {
            $this->stock->discardOverflow();
            $this->discardChanges->__invoke();

            return $this->refusals->for($e);
        } catch (Throwable $e) {
            $this->discardChanges->__invoke();

            throw $e;
        }
    }

    /** @param array{error: string, target: string, ship: string, outbound: list<array<string, string>>, return: list<array<string, string>>}|null $rejected */
    private function page(Player $player, string $sourceId, ?array $rejected = null): Response
    {
        return $this->render('trade/index.html.twig', [
            'routes' => $this->overview->routes($player),
            'options' => $this->overview->options($player, $sourceId),
            'rejected' => $rejected,
            'csrfToken' => $this->csrfTokens->get(),
        ], new Response(status: $rejected === null ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    private function toPage(): Response
    {
        return $this->redirectToRoute('trade', status: Response::HTTP_SEE_OTHER);
    }

    private function player(Request $request): Player
    {
        if (!$this->csrfTokens->isValid($request->request->getString('_token'))) {
            throw new AccessDeniedHttpException('Ungültiges oder fehlendes CSRF-Token.');
        }

        return $this->currentPlayer();
    }

    private function currentPlayer(): Player
    {
        return $this->demoSession->findPlayer() ?? throw $this->createNotFoundException('Kein Spielstand.');
    }

    private function ownPlanet(Player $player, string $id): Planet
    {
        $planet = Uuid::isValid($id) ? $this->planets->find(new PlanetId($id)) : null;

        return $planet?->isOwnedBy($player) === true ? $planet : throw $this->createNotFoundException('Planet nicht gefunden.');
    }

    private function ownShip(Player $player, string $id): Ship
    {
        foreach ($this->ships->findOwnedBy($player) as $ship) {
            if ((string) $ship->getId() === $id) {
                return $ship;
            }
        }

        throw $this->createNotFoundException('Schiff nicht gefunden.');
    }
}
