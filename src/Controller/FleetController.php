<?php

declare(strict_types=1);

namespace App\Controller;

use App\Common\Interface\ClockInterface;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\CsrfTokens;
use App\Common\Service\DiscardChanges;
use App\Demo\Service\DemoSession;
use App\Discovery\Service\SystemExplorationService;
use App\Fleet\Command\AbortFlightCommand;
use App\Fleet\Command\CreateFleetCommand;
use App\Fleet\Command\DisbandFleetCommand;
use App\Fleet\Command\MoveFleetCommand;
use App\Fleet\Model\Fleet;
use App\Fleet\Repository\FleetRepository;
use App\Fleet\Service\MoveFleetCommandService;
use App\Fleet\ValueObject\FleetId;
use App\Fleet\ValueObject\FlightRoute;
use App\GameState\Service\FleetOverviewService;
use App\GameState\Service\RefusalText;
use App\GameState\Service\ShipOptionService;
use App\GameState\ValueObject\DurationLabel;
use App\GameState\ValueObject\FlightPreview;
use App\GameState\ValueObject\ObjectLabel;
use App\Planet\Model\Planet;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\POI\Model\SalvageableField;
use App\POI\Repository\PoiRepository;
use App\POI\ValueObject\PoiId;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Command\RepairShipCommand;
use App\Ship\Command\BuildShipCommand;
use App\Ship\Command\JettisonCargoCommand;
use App\Ship\Command\LoadCargoCommand;
use App\Ship\Command\StartSalvageCommand;
use App\Ship\Command\StartShuttleCommand;
use App\Ship\Command\StopSalvageCommand;
use App\Ship\ValueObject\SalvageLimit;
use App\Ship\Command\StopShuttleCommand;
use App\Ship\Command\UnloadCargoCommand;
use App\Ship\Exception\InsufficientResourcesException;
use App\Ship\Model\Ship;
use App\Ship\Repository\ShipRepository;
use App\Ship\Service\JettisonCargoCommandService;
use App\Ship\Service\UnloadStorageCheck;
use App\Ship\ValueObject\ShipClass;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\Repository\SolarSystemRepository;
use App\SolarSystem\ValueObject\SolarSystemId;
use Closure;
use DomainException;
use Ramsey\Uuid\Uuid;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Throwable;

/**
 * T-315: Schiffe bauen und Flotten bewegen, mit denselben Commands wie die Konsole.
 * Fremde und unbekannte IDs ergeben 404, Ziele in nicht erkundeten Systemen auch (T-363).
 */
final class FleetController extends AbstractController
{
    /** T-376: Wert im Feld `resource` für Passagiere. */
    public const PASSENGERS = 'population';

    public function __construct(
        private readonly DemoSession $demoSession,
        private readonly CommandBusInterface $bus,
        private readonly CsrfTokens $csrfTokens,
        private readonly DiscardChanges $discardChanges,
        private readonly RefusalText $refusals,
        private readonly FleetOverviewService $overview,
        private readonly ShipOptionService $shipOptions,
        private readonly MoveFleetCommandService $movement,
        private readonly FleetRepository $fleets,
        private readonly ShipRepository $ships,
        private readonly PlanetRepository $planets,
        private readonly SolarSystemRepository $systems,
        private readonly PoiRepository $pois,
        private readonly ClockInterface $clock,
        private readonly StockLedger $stock,
        private readonly UnloadStorageCheck $storageCheck,
        private readonly JettisonCargoCommandService $jettison,
        private readonly SystemExplorationService $exploration,
    ) {
    }

    #[Route('/fleets', name: 'fleets', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('fleet/index.html.twig', [
            'overview' => $this->overview->forPlayer($this->demoSession->getOrCreatePlayer()),
            'csrfToken' => $this->csrfTokens->get(),
        ]);
    }

    #[Route('/planets/{planetId}/ships', name: 'ship_build', requirements: ['planetId' => Requirement::UUID], methods: ['POST'])]
    public function build(Request $request, string $planetId): Response
    {
        $player = $this->player($request);
        $planet = $this->planet($planetId);
        if (!$planet->isOwnedBy($player)) {
            throw $this->createNotFoundException('Planet nicht gefunden.');
        }
        $value = $request->request->getString('type');
        $class = ShipClass::tryFrom($value);
        $type = ShipType::tryFrom($value)
            ?? (in_array($class, ShipClass::OFFERED, true) ? $class : null)
            ?? throw new BadRequestHttpException('Unbekannter Schiffstyp.');

        return $this->run(
            function () use ($planet, $type): string {
                $this->bus->dispatch($type instanceof ShipClass
                    ? new BuildShipCommand($planet->getId(), shipClass: $type)
                    : new BuildShipCommand($planet->getId(), $type));

                return sprintf('Bau gestartet: %s.', $type->getLabel());
            },
            fn (DomainException $e): array => $e instanceof InsufficientResourcesException ? $this->shipOptions->storageHints($planet, $type) : [],
        );
    }

    /** T-392: Reparatur an der Werft wie in der Konsole. */
    #[Route('/ships/{shipId}/repair', name: 'ship_repair', requirements: ['shipId' => Requirement::UUID], methods: ['POST'])]
    public function repair(Request $request, string $shipId): Response
    {
        $ship = $this->ownShip($this->player($request), $shipId);

        return $this->run(function () use ($ship): string {
            $ship = $this->bus->dispatch(new RepairShipCommand($ship->getId()));

            return sprintf('Reparatur gestartet: %s, fertig in %s.', ObjectLabel::ship($ship), DurationLabel::until($ship->getRepairFinishedAt(), $this->clock->now()));
        });
    }

    /**
     * T-327: Rohstoffe umladen, nur für eigene Schiffe an eigenen Planeten. Stationen haben keinen Besitzer.
     * Schiffe im Flug lehnt das Command ab.
     */
    #[Route('/ships/{shipId}/cargo', name: 'ship_cargo', requirements: ['shipId' => Requirement::UUID], methods: ['POST'])]
    public function cargo(Request $request, string $shipId): Response
    {
        $player = $this->player($request);
        $ship = $this->ownShip($player, $shipId);
        $passengers = $request->request->getString('resource') === self::PASSENGERS;
        // T-376: An einer Ruine dürfen nur Passagiere aussteigen.
        $resettles = $passengers && $request->request->getString('action') === 'unload' && $ship->getPlanet()?->isRuin() === true;
        if ($ship->getStation() !== null || (!$resettles && $ship->getPlanet()?->isOwnedBy($player) === false)) {
            throw $this->createNotFoundException('Schiff nicht gefunden.');
        }
        $resource = $passengers ? null : ResourceType::tryFrom($request->request->getString('resource'))
                ?? throw new BadRequestHttpException('Unbekannter Rohstoff.');
        $amount = filter_var($request->request->getString('amount'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($amount === false) {
            throw new BadRequestHttpException('Ungültige Menge.');
        }
        $load = match ($request->request->getString('action')) {
            'load' => true,
            'unload' => false,
            default => throw new BadRequestHttpException('Unbekannte Aktion.'),
        };

        if ($resource === null) {
            return $this->run(fn (): string => $this->movePassengers($ship, $amount, $load));
        }

        return $this->run(function () use ($ship, $resource, $amount, $load): string {
            if (!$load) {
                $this->storageCheck->assertFits($ship, $resource, $amount);
            }
            $landed = $load ? $amount : $ship->getPlanet()?->getCargoLanding($this->clock->now())->landed($resource, $amount) ?? $amount;
            $resources = [$resource->value => $amount];
            $this->bus->dispatch($load
                ? new LoadCargoCommand($ship->getId(), $resources)
                : new UnloadCargoCommand($ship->getId(), $resources));

            return sprintf('%d %s %s %s.', $amount, $resource->getLabel(), $load ? 'geladen auf' : 'entladen von', ObjectLabel::ship($ship))
                . ($landed === $amount ? '' : sprintf(' Ohne Raumhafen kamen %d an, %d gingen beim Eintritt verloren.', $landed, $amount - $landed));
        });
    }

    /** T-376 */
    private function movePassengers(Ship $ship, int $amount, bool $load): string
    {
        if ($load) {
            $this->bus->dispatch(new LoadCargoCommand($ship->getId(), popCount: $amount));

            return sprintf('%d Einwohner geladen auf %s.', $amount, ObjectLabel::ship($ship));
        }
        $onBoard = $ship->getCargo()->getPopCount();
        $ruin = $ship->getPlanet()?->isRuin() === true;
        $label = ObjectLabel::ship($ship);
        $after = $this->bus->dispatch(new UnloadCargoCommand($ship->getId(), popCount: $amount));
        // Neu laden: Die Weltsperre leert den EntityManager.
        $left = $onBoard - ($this->ships->find($after->getId()) ?? $after)->getCargo()->getPopCount();

        return sprintf('%d Einwohner ausgestiegen aus %s.', $left, $label)
            . ($ruin ? ' Die Ruine ist wieder besiedelt.' : '')
            . ($left === $amount ? '' : sprintf(' %d bleiben an Bord: Es fehlt Wohnraum.', $amount - $left));
    }

    /** T-204: Bergung wie in der Konsole, nur für Schiffe an eigenen Planeten. Das Ziel ist `Feld:Rohstoff`. T-405: mit Grenze. */
    #[Route('/ships/{shipId}/salvage', name: 'ship_salvage_start', requirements: ['shipId' => Requirement::UUID], methods: ['POST'])]
    public function startSalvage(Request $request, string $shipId): Response
    {
        $ship = $this->shipAtOwnPlanet($this->player($request), $shipId);
        [$poiId, $value] = explode(':', $request->request->getString('target'), 2) + [1 => ''];
        if (!Uuid::isValid($poiId)) {
            throw new BadRequestHttpException('Unbekanntes Bergungsziel.');
        }
        $resource = ResourceType::tryFrom($value) ?? throw new BadRequestHttpException('Unbekannter Rohstoff.');

        $limitType = $request->request->getString('limit_type');
        $limitValue = trim($request->request->getString('limit'));

        return $this->run(function () use ($ship, $poiId, $resource, $limitType, $limitValue): string {
            // Keine Zahl und zu große Zahlen werden 0 bzw. PHP_INT_MAX, beides lehnt `SalvageLimit` ab.
            $number = ctype_digit($limitValue) ? (int) $limitValue : 0;
            $limit = match ($limitType) {
                'amount' => SalvageLimit::amount($number),
                'hours' => SalvageLimit::hours($number),
                default => null,
            };
            // Vor dem Start lesen: das Tempo gehört zum Feld.
            $field = $this->pois->find(new PoiId($poiId));
            $rate = $field instanceof SalvageableField ? $field->getSalvageRatePerMinute() : 0;
            $ship = $this->bus->dispatch(new StartSalvageCommand($ship->getId(), new PoiId($poiId), $resource, $limit));

            return sprintf('Bergung gestartet: %s birgt %s, %d je Minute.', ObjectLabel::ship($ship), $resource->getLabel(), $rate);
        });
    }

    #[Route('/ships/{shipId}/salvage/stop', name: 'ship_salvage_stop', requirements: ['shipId' => Requirement::UUID], methods: ['POST'])]
    public function stopSalvage(Request $request, string $shipId): Response
    {
        $ship = $this->shipAtOwnPlanet($this->player($request), $shipId);

        return $this->run(function () use ($ship): string {
            $this->bus->dispatch(new StopSalvageCommand($ship->getId()));

            return 'Bergung beendet.';
        });
    }

    /** T-397: Ein Schiff räumt ein Feld allein, wie in der Konsole. Wo es gerade liegt, ist egal. */
    #[Route('/shuttles', name: 'ship_shuttle_start', methods: ['POST'])]
    public function startShuttle(Request $request): Response
    {
        $player = $this->player($request);
        $ship = $this->ownShip($player, $request->request->getString('ship'));
        $fieldId = $request->request->getString('field');
        if (!Uuid::isValid($fieldId)) {
            throw new BadRequestHttpException('Unbekanntes Bergungsziel.');
        }
        $target = $this->planet($request->request->getString('target'));
        if (!$target->isOwnedBy($player)) {
            throw $this->createNotFoundException('Planet nicht gefunden.');
        }

        return $this->run(function () use ($player, $ship, $fieldId, $target): string {
            $ship = $this->bus->dispatch(new StartShuttleCommand($player->getId(), $ship->getId(), new PoiId($fieldId), $target->getId()));

            return sprintf('%s pendelt jetzt und bringt alles nach %s. Es geht mit dem nächsten Tick los.', ObjectLabel::ship($ship), ObjectLabel::planet($target));
        });
    }

    #[Route('/ships/{shipId}/shuttle/stop', name: 'ship_shuttle_stop', requirements: ['shipId' => Requirement::UUID], methods: ['POST'])]
    public function stopShuttle(Request $request, string $shipId): Response
    {
        $player = $this->player($request);
        $ship = $this->ownShip($player, $shipId);

        return $this->run(function () use ($player, $ship): string {
            $this->bus->dispatch(new StopShuttleCommand($player->getId(), $ship->getId()));

            return 'Pendeln beendet. Schiff und Fracht bleiben, wo sie sind, ein laufender Flug geht zu Ende.';
        });
    }

    /** T-350: Die Rückfrage vor dem Abwerfen. Liest nur, darum GET ohne Token. */
    #[Route('/ships/{shipId}/jettison', name: 'ship_jettison_confirm', requirements: ['shipId' => Requirement::UUID], methods: ['GET'])]
    public function confirmJettison(Request $request, string $shipId): Response
    {
        $player = $this->currentPlayer();
        $ship = $this->ownShip($player, $shipId);
        [$resource, $amount] = self::jettisonInput($request->query);
        try {
            $this->jettison->check($player->getId(), $ship->getId(), $resource, $amount);
        } catch (DomainException $e) {
            $this->addFlash('error', $this->refusals->for($e));

            return $this->redirectToRoute('fleets', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('fleet/jettison.html.twig', [
            'shipId' => (string) $ship->getId(),
            'ship' => ObjectLabel::ship($ship),
            'resource' => $resource,
            'amount' => $amount,
            'csrfToken' => $this->csrfTokens->get(),
        ]);
    }

    #[Route('/ships/{shipId}/jettison', name: 'ship_jettison', requirements: ['shipId' => Requirement::UUID], methods: ['POST'])]
    public function jettison(Request $request, string $shipId): Response
    {
        $player = $this->player($request);
        $ship = $this->ownShip($player, $shipId);
        [$resource, $amount] = self::jettisonInput($request->request);

        return $this->run(function () use ($player, $ship, $resource, $amount): string {
            $this->bus->dispatch(new JettisonCargoCommand($player->getId(), $ship->getId(), $resource, $amount));

            return sprintf('%d %s von %s abgeworfen.', $amount, $resource->getLabel(), ObjectLabel::ship($ship));
        });
    }

    /**
     * Eine Menge, die keine ganze Zahl ist, wird zu 0 und damit vom Command abgelehnt.
     *
     * @return array{ResourceType, int}
     */
    private static function jettisonInput(InputBag $input): array
    {
        $resource = ResourceType::tryFrom($input->getString('resource'))
            ?? throw new BadRequestHttpException('Unbekannter Rohstoff.');

        return [$resource, (int) filter_var($input->getString('amount'), FILTER_VALIDATE_INT)];
    }

    #[Route('/fleets', name: 'fleet_create', methods: ['POST'])]
    public function create(Request $request): Response
    {
        $player = $this->player($request);
        $own = [];
        foreach ($this->ships->findOwnedBy($player) as $ship) {
            $own[(string) $ship->getId()] = $ship->getId();
        }
        $shipIds = [];
        foreach ($request->request->all('ships') as $id) {
            $shipIds[] = (is_string($id) ? $own[$id] ?? null : null) ?? throw $this->createNotFoundException('Schiff nicht gefunden.');
        }

        return $this->run(function () use ($player, $shipIds): string {
            $fleet = $this->bus->dispatch(new CreateFleetCommand($player->getId(), $shipIds));

            return sprintf('%s gebildet.', ObjectLabel::fleet($fleet));
        });
    }

    /** Vorschau vor dem Start. Liest nur, darum GET ohne Token. */
    #[Route('/fleets/{fleetId}/flight', name: 'fleet_flight', requirements: ['fleetId' => Requirement::UUID], methods: ['GET'])]
    public function flight(Request $request, string $fleetId): Response
    {
        $player = $this->currentPlayer();
        $fleet = $this->ownFleet($player, $fleetId);
        $target = $this->place($player, $request->query->getString('target'));

        $routes = [];
        $error = null;
        try {
            $routes = array_map(
                fn (FlightRoute $route): FlightPreview => $this->overview->flightPreview($player, $route),
                $this->movement->suggestions($fleet->getId(), $target->getId()),
            );
        } catch (DomainException $e) {
            $error = $this->refusals->for($e);
        }

        return $this->render('fleet/flight.html.twig', [
            'fleet' => $this->overview->forFleet($fleet),
            'targetId' => (string) $target->getId(),
            'target' => ObjectLabel::place($target),
            'targets' => $this->overview->targets($player),
            'routes' => $routes,
            'error' => $error,
            'csrfToken' => $this->csrfTokens->get(),
        ]);
    }

    #[Route('/fleets/{fleetId}/move', name: 'fleet_move', requirements: ['fleetId' => Requirement::UUID], methods: ['POST'])]
    public function move(Request $request, string $fleetId): Response
    {
        $player = $this->player($request);
        $fleet = $this->ownFleet($player, $fleetId);
        $target = $this->place($player, $request->request->getString('target'));
        $fullTank = $request->request->getBoolean('full_tank');
        $stops = ChosenStops::fromRequest($request);

        return $this->run(function () use ($fleet, $target, $fullTank, $stops): string {
            $fleet = $this->bus->dispatch(new MoveFleetCommand($fleet->getId(), $target->getId(), $fullTank, $stops));

            return sprintf(
                '%s fliegt %s. %s in %s.',
                ObjectLabel::fleet($fleet),
                ObjectLabel::toPlace($target),
                $fleet->isFlyingToStopover() ? 'Erster Zwischenstopp' : 'Ankunft',
                DurationLabel::until($fleet->getArrivedAt(), $this->clock->now()),
            );
        });
    }

    #[Route('/fleets/{fleetId}/abort', name: 'fleet_abort', requirements: ['fleetId' => Requirement::UUID], methods: ['POST'])]
    public function abort(Request $request, string $fleetId): Response
    {
        $player = $this->player($request);
        $fleet = $this->ownFleet($player, $fleetId);

        return $this->run(function () use ($player, $fleet): string {
            $fleet = $this->bus->dispatch(new AbortFlightCommand($player->getId(), $fleet->getId()));

            return $fleet->isDocked()
                ? sprintf('Flug abgebrochen, %s bleibt am Zwischenstopp.', ObjectLabel::fleet($fleet))
                : sprintf(
                    'Flug abgebrochen, %s fliegt %s. Ankunft in %s.',
                    ObjectLabel::fleet($fleet),
                    ObjectLabel::toPlace($fleet->getTarget()),
                    DurationLabel::until($fleet->getArrivedAt(), $this->clock->now()),
                );
        });
    }

    #[Route('/fleets/{fleetId}/disband', name: 'fleet_disband', requirements: ['fleetId' => Requirement::UUID], methods: ['POST'])]
    public function disband(Request $request, string $fleetId): Response
    {
        $fleet = $this->ownFleet($this->player($request), $fleetId);

        return $this->run(function () use ($fleet): string {
            $label = ObjectLabel::fleet($fleet);
            $this->bus->dispatch(new DisbandFleetCommand($fleet->getId()));

            return sprintf('%s aufgelöst.', $label);
        });
    }

    /**
     * @param Closure(): string                           $action führt das Command aus und liefert die Erfolgsmeldung
     * @param (Closure(DomainException): list<string>)|null $hints  Hinweise zu einer Ablehnung
     */
    private function run(Closure $action, ?Closure $hints = null): Response
    {
        try {
            $this->addFlash('success', $action());
        } catch (DomainException $e) {
            // Vor dem Verwerfen: die Hinweise brauchen den noch geladenen Planeten.
            $lines = $hints === null ? [] : $hints($e);
            $this->stock->discardOverflow();
            $this->discardChanges->__invoke();
            $this->addFlash('error', implode(' ', [$this->refusals->for($e), ...$lines]));
        } catch (Throwable $e) {
            $this->discardChanges->__invoke();

            throw $e;
        }

        return $this->redirectToRoute('fleets', status: Response::HTTP_SEE_OTHER);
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

    private function ownFleet(Player $player, string $fleetId): Fleet
    {
        $fleet = $this->fleets->find(new FleetId($fleetId));

        return $fleet?->getPlayer()->getId()->equals($player->getId()) === true
            ? $fleet
            : throw $this->createNotFoundException('Flotte nicht gefunden.');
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

    private function shipAtOwnPlanet(Player $player, string $shipId): Ship
    {
        $ship = $this->ownShip($player, $shipId);

        return $ship->getPlanet()?->isOwnedBy($player) === true ? $ship : throw $this->createNotFoundException('Schiff nicht gefunden.');
    }

    /** T-333: Ein System steht für seinen Rand. T-363: Was in einem nicht erkundeten System liegt, gibt es für den Spieler nicht. */
    private function place(Player $player, string $id): Planet|SolarSystem
    {
        $place = (Uuid::isValid($id) ? $this->systems->find(new SolarSystemId($id)) : null) ?? $this->planet($id);
        $system = $place instanceof Planet ? $place->getSolarSystem() : $place;

        return $system === null || $this->exploration->isExplored($player, $system)
            ? $place
            : throw $this->createNotFoundException('Ziel nicht gefunden.');
    }

    private function planet(string $planetId): Planet
    {
        $planet = Uuid::isValid($planetId) ? $this->planets->find(new PlanetId($planetId)) : null;

        return $planet ?? throw $this->createNotFoundException('Planet nicht gefunden.');
    }
}
