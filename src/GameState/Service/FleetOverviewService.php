<?php

declare(strict_types=1);

namespace App\GameState\Service;

use App\Common\Interface\ClockInterface;
use App\Discovery\Service\SystemExplorationService;
use App\Fleet\Model\Fleet;
use App\Fleet\Repository\FleetRepository;
use App\Fleet\Service\DriveService;
use App\Fleet\Service\FleetRouteService;
use App\Fleet\ValueObject\Drives;
use App\Fleet\ValueObject\FlightRoute;
use App\Fleet\ValueObject\FlightSegment;
use App\Fleet\ValueObject\RouteName;
use App\Fleet\ValueObject\StopRefuel;
use App\GameState\ValueObject\CargoItem;
use App\GameState\ValueObject\DurationLabel;
use App\GameState\ValueObject\FleetOverview;
use App\GameState\ValueObject\FleetStatusView;
use App\GameState\ValueObject\FlightPreview;
use App\GameState\ValueObject\FlightSegmentView;
use App\GameState\ValueObject\FlightTargets;
use App\GameState\ValueObject\HomeDistance;
use App\GameState\ValueObject\JettisonShip;
use App\GameState\ValueObject\ObjectLabel;
use App\GameState\ValueObject\PlanetShips;
use App\GameState\ValueObject\SalvageStatus;
use App\GameState\ValueObject\ShipRepairOption;
use App\GameState\ValueObject\ShipStatus;
use App\GameState\ValueObject\StopView;
use App\Planet\Model\Planet;
use App\Planet\Repository\PlanetRepository;
use App\Player\Model\Player;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\Repository\ShipRepository;
use App\Ship\Service\JettisonCargoCommandService;
use App\Ship\ValueObject\FleetSupplies;
use App\Ship\Service\RepairShipCommandService;
use App\Ship\Service\ShipBlueprintRegistry;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\Trade\Service\StrandedFleetService;
use DateTimeImmutable;

/**
 * T-315: Schiffe, Flotten und Flugziele eines Spielers für die Anzeige. Nur lesend.
 */
readonly class FleetOverviewService
{
    public function __construct(
        private ShipRepository $ships,
        private FleetRepository $fleets,
        private PlanetRepository $planets,
        private DriveService $drives,
        private FleetRouteService $routes,
        private ShipOptionService $shipOptions,
        private RefusalText $refusals,
        private JettisonCargoCommandService $jettison,
        private ClockInterface $clock,
        private SystemExplorationService $exploration,
        private StrandedFleetService $strandedFleets,
        private SalvageOverviewService $salvage,
        private ShipBlueprintRegistry $blueprints,
        private RepairShipCommandService $repairs,
        private ShuttleOverviewService $shuttles,
    ) {
    }

    public function forPlayer(Player $player): FleetOverview
    {
        $now = $this->clock->now();
        $drives = $this->drives->drivesOf($player);

        $docked = [];
        $stray = [];
        $jettison = [];
        foreach ($this->ships->findOwnedBy($player) as $ship) {
            $cargo = $this->jettisonCargo($ship, $now);
            if ($cargo !== []) {
                $jettison[] = new JettisonShip((string) $ship->getId(), ObjectLabel::ship($ship), $cargo);
            }
            $planet = $ship->getPlanet();
            if ($planet?->isOwnedBy($player) === true) {
                $salvage = $ship->getType()->isSalvage() && $ship->isReady($now) && !$ship->isShuttling() ? $this->salvage->statusOf($ship, $now) : null;
                $docked[(string) $planet->getId()][] = $this->ship($ship, $drives, $now, $salvage);
            } elseif ($ship->getFleet() === null) {
                $stray[] = $this->ship($ship, $drives, $now);
            }
        }

        $planets = [];
        foreach ($player->getPlanets() as $planet) {
            $id = (string) $planet->getId();
            $stock = [];
            foreach ($planet->getResources() as $resource) {
                $stock[$resource->getType()->value] = $resource->getAmount();
            }
            $planets[] = new PlanetShips($id, ObjectLabel::planet($planet), $docked[$id] ?? [], $this->shipOptions->forPlanet($planet), $stock, $planet->getCargoLanding($now), $planet->getPopulation()->getFree());
        }

        $fleets = [];
        foreach ($this->fleets->findBy(['player' => $player], ['id' => 'ASC']) as $fleet) {
            $fleets[] = $this->fleet($fleet, $drives, $now);
        }

        return new FleetOverview($planets, $stray, $fleets, $this->targets($player), $jettison, $this->shuttles->running($player), $this->shuttles->options($player));
    }

    /** @return list<array{resource: ResourceType, onBoard: int, max: int}> */
    private function jettisonCargo(Ship $ship, DateTimeImmutable $now): array
    {
        $allowed = $this->jettison->jettisonable($ship);
        $cargo = [];
        foreach (FleetSupplies::cargoAt($ship, $now)->getResources() as $value => $onBoard) {
            $cargo[] = ['resource' => ResourceType::from($value), 'onBoard' => $onBoard, 'max' => $allowed[$value] ?? 0];
        }

        return $cargo;
    }

    public function forFleet(Fleet $fleet): FleetStatusView
    {
        return $this->fleet($fleet, $this->drives->drivesOf($fleet->getPlayer()), $this->clock->now());
    }

    public function forShip(Ship $ship, Player $player): ShipStatus
    {
        return $this->ship($ship, $this->drives->drivesOf($player), $this->clock->now());
    }

    /** T-368: Die einzige Stelle, die einen Abschnitt benennt: unentdeckte Systeme bleiben ohne Namen. */
    public function segmentView(?Player $player, FlightSegment $segment): FlightSegmentView
    {
        $to = $segment->to;

        return FlightSegmentView::of($segment, !$to instanceof SolarSystem || ($player !== null && $this->exploration->isKnown($player, $to)));
    }

    public function flightPreview(?Player $player, FlightRoute $route): FlightPreview
    {
        return new FlightPreview(
            DurationLabel::fromSeconds($route->seconds()),
            $route->ticks(),
            $route->supplies(),
            array_map(static fn (StopRefuel $stop): StopView => new StopView(ObjectLabel::planet($stop->planet), self::byLabel($stop->amounts), $stop->isShort()), $route->refuels),
            self::byLabel($route->cargoUse),
            self::byLabel($route->cargoHome),
            array_map(
                fn (FlightSegment $segment): FlightSegmentView => $this->segmentView($player, $segment),
                $route->segments(),
            ),
            array_map(static fn (RouteName $name): string => $name->getLabel(), $route->names),
            $route->stopIds(),
        );
    }

    /**
     * @param array<string, int> $amounts ResourceType-Wert => Menge
     *
     * @return array<string, int> Name => Menge
     */
    public static function byLabel(array $amounts): array
    {
        $labelled = [];
        foreach ($amounts as $resource => $amount) {
            $labelled[ResourceType::from($resource)->getLabel()] = $amount;
        }

        return $labelled;
    }

    /**
     * T-363: Planeten und Ränder (T-333) der erkundeten Systeme wie in der Konsole, das nächste System zur Heimat zuerst.
     *
     * @return list<FlightTargets>
     */
    public function targets(Player $player): array
    {
        $distance = HomeDistance::of($player);
        $groups = [];
        $explored = $this->exploration->exploredSystems($player);
        foreach ($this->planets->findAll() as $planet) {
            $system = $planet->getSolarSystem();
            if ($system !== null && !isset($explored[(string) $system->getId()])) {
                continue;
            }
            $key = $system === null ? '' : (string) $system->getId();
            $groups[$key] ??= [
                'steps' => $distance->steps($system),
                'distance' => $distance->label($system),
                'name' => $system?->getName() ?? 'Unbekanntes System',
                'planets' => [],
                'rim' => $key,
            ];
            $owner = match (true) {
                $planet->isOwnedBy($player) => 'eigen',
                $planet->getPlayer() === null => ObjectLabel::free($planet),
                default => 'fremd',
            };
            $groups[$key]['planets'][(string) $planet->getId()] = sprintf('%s (%s)', ObjectLabel::planetInSystem($planet), $owner);
        }
        usort($groups, static fn (array $a, array $b): int => [$a['steps'] ?? PHP_INT_MAX, $a['name']] <=> [$b['steps'] ?? PHP_INT_MAX, $b['name']]);

        return array_map(static function (array $group): FlightTargets {
            asort($group['planets']);
            $rim = $group['rim'] === '' ? [] : [$group['rim'] => 'Rand des Systems'];

            return new FlightTargets(
                $group['distance'] === null ? $group['name'] : sprintf('%s (%s)', $group['name'], $group['distance']),
                [...$group['planets'], ...$rim],
            );
        }, $groups);
    }

    private function fleet(Fleet $fleet, Drives $drives, DateTimeImmutable $now): FleetStatusView
    {
        $origin = $fleet->getOrigin();
        $inTransit = $fleet->isInTransit();
        $waiting = $fleet->isWaitingAtStopover();
        $onRoute = $fleet->getRouteDestination() !== null;
        $waitingCause = $this->routes->waitingCause($fleet);
        // Das Kolonieschiff zuerst, dann die Begleiter (T-328).
        $ships = $fleet->getShips()->toArray();
        usort($ships, static fn (Ship $a, Ship $b): int => ($b->getType() === ShipType::COLONY_SHIP) <=> ($a->getType() === ShipType::COLONY_SHIP));

        return new FleetStatusView(
            (string) $fleet->getId(),
            ObjectLabel::fleet($fleet),
            array_map(fn (Ship $ship): ShipStatus => $this->ship($ship, $drives, $now), $ships),
            $inTransit,
            $origin === null ? null : (string) $origin->getId(),
            self::placeLabel($origin),
            $origin instanceof Planet && $origin->isOwnedBy($fleet->getPlayer()),
            $inTransit || $waiting ? self::placeLabel($fleet->getDestination()) : null,
            $inTransit ? self::placeLabel($fleet->getTarget()) : null,
            $inTransit ? DurationLabel::secondsUntil($fleet->getArrivedAt(), $now) : null,
            $onRoute ? $fleet->getRouteLeg() : null,
            $onRoute ? $fleet->getRouteLegs() : null,
            $waiting,
            $waitingCause === null ? null : $this->refusals->for($waitingCause),
            $fleet->getColonyFlight(),
            $fleet->isAtRim(),
            $this->routes->canLeaveRim($fleet, $now),
            $fleet->isRouteChanged(),
            $this->strandedFleets->secondsUntilEmergencyFlight($fleet, $now),
        );
    }

    private function ship(Ship $ship, Drives $drives, DateTimeImmutable $now, ?SalvageStatus $salvage = null): ShipStatus
    {
        $fleet = $ship->getFleet();
        $planet = $ship->getPlanet();
        // Abgebucht wird bei der Ankunft, angezeigt wird der Stand von jetzt.
        $used = $fleet?->isInTransit() === true ? $fleet->getUsedSupplies($now) : 0;

        $cargo = [];
        $hold = FleetSupplies::cargoAt($ship, $now);
        foreach ($hold->getResources() as $value => $amount) {
            $cargo[] = new CargoItem(ResourceType::from($value), $amount);
        }

        $maxHull = $this->blueprints->hullOf($ship);
        $hull = min($maxHull, $ship->getHullDamagedTo($now) ?? $maxHull);
        $repairing = $ship->isUnderRepair($now);
        $repair = null;
        if ($hull < $maxHull && !$repairing && $planet !== null && $planet->getPlayer() === $ship->getOwner()) {
            $cost = $this->repairs->getCost($ship);
            $blocker = $this->repairs->findBlocker($ship);
            $resources = [];
            foreach ($cost->resources as $value => $amount) {
                $resources[] = new CargoItem(ResourceType::from($value), $amount);
            }
            $repair = new ShipRepairOption($resources, DurationLabel::fromSeconds($cost->seconds), $blocker === null ? null : $this->refusals->for($blocker));
        }

        return new ShipStatus(
            (string) $ship->getId(),
            ObjectLabel::ship($ship),
            $ship->isReady($now) ? null : DurationLabel::secondsUntil($ship->getFinishedAt(), $now),
            max(0, $ship->getTankTicks() - $used),
            $drives->tankTicks($ship->getType()),
            $ship->isSalvaging() ? ($ship->getSalvageResourceType()?->getLabel() ?? 'Rohstoffe') : null,
            match (true) {
                $planet !== null => ObjectLabel::planet($planet),
                $ship->getStation() !== null => 'Raumstation',
                $fleet?->isAtRim() === true => self::placeLabel($fleet->getOrigin()),
                default => null,
            },
            $fleet === null ? null : (string) $fleet->getId(),
            $fleet === null ? null : ObjectLabel::fleet($fleet),
            $cargo,
            $hold->getPopCount(),
            max(0, $ship->getCargoVolumeCapacity() - $hold->usedVolume()),
            $ship->getCargoVolumeCapacity(),
            $salvage,
            $hull,
            $maxHull,
            $repairing ? DurationLabel::secondsUntil($ship->getRepairFinishedAt(), $now) : null,
            $repair,
            $ship->getType()->isTransport() || $ship->getType() === ShipType::COLONY_SHIP,
            $ship->isReady($now) && $hold->getPopCount() > 0 && $planet?->isRuin() === true,
            $this->shuttles->statusOf($ship),
        );
    }

    private static function placeLabel(Planet|SolarSystem|null $place): ?string
    {
        return $place === null ? null : ObjectLabel::place($place);
    }
}
