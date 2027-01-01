<?php

declare(strict_types=1);

namespace App\Controller;

use App\Battle\Command\AttackNestCommand;
use App\Common\Interface\ClockInterface;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\CsrfTokens;
use App\Common\Service\DiscardChanges;
use App\Demo\Service\DemoSession;
use App\Discovery\Repository\PlayerSystemDiscoveryRepository;
use App\Discovery\Service\SystemExplorationService;
use App\Fleet\Model\Fleet;
use App\Fleet\Repository\FleetRepository;
use App\Fleet\ValueObject\FleetId;
use App\GameState\Service\FleetOverviewService;
use App\GameState\Service\GalaxyOverviewService;
use App\GameState\Service\RefusalText;
use App\GameState\ValueObject\BattleReport;
use App\GameState\ValueObject\DurationLabel;
use App\GameState\ValueObject\ObjectLabel;
use App\Planet\Command\AbortColonyFlightCommand;
use App\Planet\Command\ColonizePlanetCommand;
use App\Planet\Model\Planet;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\POI\Model\PirateNest;
use App\POI\Repository\PoiRepository;
use App\POI\ValueObject\PoiId;
use App\Probe\Command\BuildProbeCommand;
use App\Probe\Command\LaunchProbeCommand;
use App\Probe\Model\Probe;
use App\Probe\Repository\ProbeRepository;
use App\Probe\ValueObject\ProbeType;
use App\Ship\Model\Ship;
use App\Ship\Repository\ShipRepository;
use App\Ship\ValueObject\ShipId;
use App\SolarSystem\Repository\SolarSystemRepository;
use App\SolarSystem\ValueObject\SolarSystemId;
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
 * T-316: Entdeckte Systeme ansehen und Planeten kolonisieren, mit denselben Commands wie die Konsole.
 * Fremde und unbekannte IDs ergeben 404, Planeten nicht erkundeter Systeme auch (T-363).
 */
#[Route('/galaxy')]
final class GalaxyController extends AbstractController
{
    public function __construct(
        private readonly DemoSession $demoSession,
        private readonly CommandBusInterface $bus,
        private readonly CsrfTokens $csrfTokens,
        private readonly DiscardChanges $discardChanges,
        private readonly RefusalText $refusals,
        private readonly GalaxyOverviewService $overview,
        private readonly FleetOverviewService $fleetOverview,
        private readonly FleetRepository $fleets,
        private readonly ShipRepository $ships,
        private readonly PlanetRepository $planets,
        private readonly ClockInterface $clock,
        private readonly SolarSystemRepository $systems,
        private readonly PlayerSystemDiscoveryRepository $discoveries,
        private readonly ProbeRepository $probes,
        private readonly PoiRepository $pois,
        private readonly SystemExplorationService $exploration,
    ) {
    }

    #[Route('', name: 'galaxy', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('galaxy/index.html.twig', [
            'overview' => $this->overview->forPlayer($this->demoSession->getOrCreatePlayer()),
            'csrfToken' => $this->csrfTokens->get(),
        ]);
    }

    /** Vorschau vor dem Start. Liest nur, darum GET ohne Token. */
    #[Route('/colonize', name: 'colony_flight', methods: ['GET'])]
    public function flight(Request $request): Response
    {
        $player = $this->currentPlayer();
        $ship = $this->ownShip($player, $request->query->getString('ship'));
        $target = $this->visiblePlanet($player, $request->query->getString('target'));
        $escorts = $this->ownEscorts($player, $request->query->all('escorts'));

        return $this->render('galaxy/colonize.html.twig', [
            'ship' => $this->fleetOverview->forShip($ship, $player),
            'targetId' => (string) $target->getId(),
            'target' => ObjectLabel::planet($target),
            'preview' => $this->overview->colonyPreview($ship, $target, array_column($escorts, 'id')),
            'escorts' => $escorts,
            'overview' => $this->overview->forPlayer($player),
            'csrfToken' => $this->csrfTokens->get(),
        ]);
    }

    #[Route('/colonize', name: 'colony_start', methods: ['POST'])]
    public function start(Request $request): Response
    {
        $player = $this->player($request);
        $ship = $this->ownShip($player, $request->request->getString('ship'));
        $target = $this->visiblePlanet($player, $request->request->getString('target'));
        $escorts = $this->ownEscorts($player, $request->request->all('escorts'));
        $stops = ChosenStops::fromRequest($request);

        return $this->run(function () use ($ship, $target, $escorts, $stops): string {
            $fleet = $this->bus->dispatch(new ColonizePlanetCommand($ship->getId(), $target->getId(), array_column($escorts, 'id'), $stops));

            return sprintf(
                '%s fliegt nach %s. %s in %s.',
                ObjectLabel::ship($ship),
                ObjectLabel::planet($target),
                $fleet->isFlyingToStopover() ? 'Erster Zwischenstopp' : 'Ankunft und Gründung',
                DurationLabel::until($fleet->getArrivedAt(), $this->clock->now()),
            );
        });
    }

    #[Route('/planets/{planetId}/probes', name: 'probe_build', requirements: ['planetId' => Requirement::UUID], methods: ['POST'])]
    public function buildProbe(Request $request, string $planetId): Response
    {
        $player = $this->player($request);
        $planet = $this->planets->find(new PlanetId($planetId));
        if ($planet?->isOwnedBy($player) !== true) {
            throw $this->createNotFoundException('Planet nicht gefunden.');
        }

        return $this->run(function () use ($planet): string {
            $probe = $this->bus->dispatch(new BuildProbeCommand($planet->getId(), ProbeType::SYSTEM));

            return sprintf('Bau gestartet: %s. Fertig in %s.', ObjectLabel::probe($probe), DurationLabel::until($probe->getFinishedAt(), $this->clock->now()));
        });
    }

    /** Fremde und unbekannte Sonden und unentdeckte Systeme ergeben 404. */
    #[Route('/systems/{systemId}/probe', name: 'probe_launch', requirements: ['systemId' => Requirement::UUID], methods: ['POST'])]
    public function launchProbe(Request $request, string $systemId): Response
    {
        $player = $this->player($request);
        $system = $this->systems->find(new SolarSystemId($systemId));
        if ($system === null || !$this->discoveries->isDiscovered($player, $system)) {
            throw $this->createNotFoundException('System nicht gefunden.');
        }
        $probe = $this->ownProbe($player, $request->request->getString('probe'));

        return $this->run(function () use ($player, $probe, $system): string {
            $probe = $this->bus->dispatch(new LaunchProbeCommand($player->getId(), $probe->getId(), $system->getId()));

            return sprintf(
                '%s fliegt nach %s. Ankunft in %s.',
                ObjectLabel::probe($probe),
                $system->getName(),
                DurationLabel::until($probe->getArrivesAt(), $this->clock->now()),
            );
        });
    }

    /** T-074: Fremde und unbekannte Flotten und Nester nicht erkundeter Systeme ergeben 404. */
    #[Route('/nests/{nestId}/attack', name: 'nest_attack', requirements: ['nestId' => Requirement::UUID], methods: ['POST'])]
    public function attackNest(Request $request, string $nestId): Response
    {
        $player = $this->player($request);
        $nest = $this->pois->find(new PoiId($nestId));
        if (!$nest instanceof PirateNest || !$this->exploration->isExplored($player, $nest->getSolarSystem())) {
            throw $this->createNotFoundException('Piratennest nicht gefunden.');
        }
        $fleetId = $request->request->getString('fleet');
        $fleet = $this->ownFleet($player, Uuid::isValid($fleetId) ? $fleetId : throw $this->createNotFoundException('Flotte nicht gefunden.'));

        return $this->run(function () use ($player, $fleet, $nest): string {
            $battle = $this->bus->dispatch(new AttackNestCommand($player->getId(), $fleet->getId(), $nest->getId()));
            $report = BattleReport::forNest($battle, $nest);
            if (BattleReport::isWon($battle)) {
                return $report;
            }
            $this->addFlash('info', $report);

            return '';
        });
    }

    #[Route('/flights/{fleetId}/abort', name: 'colony_abort', requirements: ['fleetId' => Requirement::UUID], methods: ['POST'])]
    public function abort(Request $request, string $fleetId): Response
    {
        $player = $this->player($request);
        $fleet = $this->ownFleet($player, $fleetId);

        return $this->run(function () use ($player, $fleet): string {
            $fleet = $this->bus->dispatch(new AbortColonyFlightCommand($player->getId(), $fleet->getId()));

            return $fleet->getColonyFlight() === null
                ? 'Kolonieflug abgebrochen, das Schiff bleibt am Zwischenstopp.'
                : sprintf(
                    'Kolonieflug abgebrochen, das Schiff fliegt mit seiner Ladung nach %s. Ankunft in %s.',
                    ObjectLabel::planet($fleet->getTargetPlanet()),
                    DurationLabel::until($fleet->getArrivedAt(), $this->clock->now()),
                );
        });
    }

    /** @param Closure(): string $action führt das Command aus und liefert die Erfolgsmeldung, leer ohne Meldung */
    private function run(Closure $action): Response
    {
        try {
            $message = $action();
            if ($message !== '') {
                $this->addFlash('success', $message);
            }
        } catch (DomainException $e) {
            $this->discardChanges->__invoke();
            $this->addFlash('error', $this->refusals->for($e));
        } catch (Throwable $e) {
            $this->discardChanges->__invoke();

            throw $e;
        }

        return $this->redirectToRoute('galaxy', status: Response::HTTP_SEE_OTHER);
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

    private function ownShip(Player $player, string $shipId): Ship
    {
        foreach ($this->ships->findOwnedBy($player) as $ship) {
            if ((string) $ship->getId() === $shipId) {
                return $ship;
            }
        }

        throw $this->createNotFoundException('Schiff nicht gefunden.');
    }

    /**
     * @param array<mixed> $shipIds aus der Anfrage
     *
     * @return list<array{id: ShipId, label: string}>
     */
    private function ownEscorts(Player $player, array $shipIds): array
    {
        $escorts = [];
        foreach ($shipIds as $id) {
            $ship = $this->ownShip($player, is_string($id) ? $id : '');
            $escorts[] = ['id' => $ship->getId(), 'label' => ObjectLabel::ship($ship)];
        }

        return $escorts;
    }

    private function ownProbe(Player $player, string $probeId): Probe
    {
        foreach ($this->probes->findOwnedBy($player) as $probe) {
            if ((string) $probe->getId() === $probeId) {
                return $probe;
            }
        }

        throw $this->createNotFoundException('Sonde nicht gefunden.');
    }

    private function ownFleet(Player $player, string $fleetId): Fleet
    {
        $fleet = $this->fleets->find(new FleetId($fleetId));

        return $fleet?->getPlayer()->getId()->equals($player->getId()) === true
            ? $fleet
            : throw $this->createNotFoundException('Flotte nicht gefunden.');
    }

    private function visiblePlanet(Player $player, string $planetId): Planet
    {
        $planet = Uuid::isValid($planetId) ? $this->planets->find(new PlanetId($planetId)) : null;

        return $planet !== null && $this->overview->isVisible($player, $planet)
            ? $planet
            : throw $this->createNotFoundException('Planet nicht gefunden.');
    }
}
