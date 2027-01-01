<?php

declare(strict_types=1);

namespace App\Planet\Service;

use App\Building\Service\BuildingCostConfig;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\ClockInterface;
use App\Discovery\Service\SystemExplorationService;
use App\Fleet\Exception\InvalidFleetCompositionException;
use App\Fleet\Exception\RouteUnavailableException;
use App\Fleet\Model\Fleet;
use App\Fleet\Repository\FleetRepository;
use App\Fleet\Service\FleetRouteService;
use App\Fleet\Service\FlightPlanner;
use App\Fleet\Service\FlightRouter;
use App\Fleet\ValueObject\ColonyFlight;
use App\Fleet\ValueObject\FleetId;
use App\Fleet\ValueObject\FleetRefusal;
use App\Fleet\ValueObject\FleetStatus;
use App\Fleet\ValueObject\FlightRoute;
use App\Planet\Exception\ColonyFlightAlreadyUnderwayException;
use App\Planet\Exception\ColonyShipNotDockedException;
use App\Planet\Exception\InsufficientColonyProvisionsException;
use App\Planet\Exception\NotAColonyShipException;
use App\Planet\Exception\PlanetAlreadyClaimedException;
use App\Planet\Exception\PlanetCapReachedException;
use App\Planet\Exception\PlanetNotFoundException;
use App\Planet\Exception\ShipNotFoundException;
use App\Planet\Exception\ShipNotReadyException;
use App\Planet\Model\Planet;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\ColonyFlightPreview;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetType;
use App\Player\Model\Player;
use App\Resource\Service\PopulationConsumptionConfig;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Exception\ShipUnderRepairException;
use App\Ship\Exception\InsufficientShipSuppliesException;
use App\Ship\Model\Ship;
use App\Ship\Repository\ShipRepository;
use App\Ship\Service\ShipTankService;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Trade\Exception\ShipAlreadyBoundException;
use App\Trade\Repository\TradeRouteRepository;
use Doctrine\ORM\EntityManagerInterface;
use DomainException;

/**
 * T-014, T-294: Schickt ein Kolonieschiff zu einem freien Planeten. Die Kolonie entsteht bei Ankunft
 * (`ColonyFlightService`), dabei wird das Schiff verbraucht.
 *
 * Bedingungen:
 * - Schiff ist COLONY_SHIP, fertig, nicht in einer Handelsroute und liegt an einem Planeten seines Spielers
 * - T-363: das System des Ziels ist erkundet
 * - Ziel existiert, ist frei und noch nicht Ziel eines eigenen Kolonieflugs
 * - T-101: Planeten-Limit, Kolonieschiffe auf dem Hinweg zählen mit
 * - anderes System: Forschung `ftl_hyperdrive` und jeder Sprung in Sprungweite (T-295, T-333); der Tank muss nur für den Hinweg reichen
 * - T-317: jeder Zwischenstopp hat beim Start genug zum Nachtanken
 * - T-332: eine gewählte Route ebenso, sonst Ablehnung
 * - T-328: Begleiter sind fertige Transporter am selben Planeten, in keiner Handelsroute
 * - T-227, T-284, T-320, T-338: der Abflugplanet gibt Wasser, Nahrung und (ohne Atemluft am Ziel) Sauerstoff für PROVISION_TICKS Ticks, das Baumaterial der
 *   SUPPLY_BUILDINGS und Zusatzeisen ab. Was nach einem Abbruch noch an Bord ist, zählt mit
 *
 * Out-of-Scope: Planet-Abandon (T-101b Folge).
 */
readonly class ColonizePlanetCommandService
{
    /** T-227, T-320: Für so viele Ticks (2 Tage) nimmt das Schiff mit, was die Siedler verbrauchen. */
    public const PROVISION_TICKS = 192;

    /** T-284: Reicht für die erste Eisenmine nach den Versorgern. */
    private const EXTRA_IRON = 50;

    /** T-227: Was eine Kolonie zur eigenen Versorgung baut: Strom, Wasser, Nahrung. */
    private const SUPPLY_BUILDINGS = [BuildingType::HUB, BuildingType::WATER_RECLAIMER, BuildingType::AGRI_DOME];

    public function __construct(
        private EntityManagerInterface $em,
        private PlanetRepository $planetRepository,
        private ShipRepository $shipRepository,
        private FleetRepository $fleetRepository,
        private TradeRouteRepository $tradeRouteRepository,
        private ClockInterface $clock,
        private PlayerPlanetCapCalculator $planetCapCalculator,
        private FlightPlanner $planner,
        private FlightRouter $router,
        private FleetRouteService $routes,
        private ShipTankService $tanks,
        private StorageRoomService $storageRoom,
        private StockLedger $stock,
        private PopulationConsumptionConfig $consumption,
        private BuildingCostConfig $buildingCosts,
        private SystemExplorationService $exploration,
    ) {
    }

    /**
     * @param list<ShipId>        $escortIds T-328: Transporter am selben Planeten
     * @param list<PlanetId>|null $stops     T-332: gewählte Stopps, NULL: die schnellste versorgte Route
     */
    public function __invoke(ShipId $shipId, PlanetId $targetPlanetId, array $escortIds = [], ?array $stops = null): Fleet
    {
        [$ships, $port, $player, $route, $provisions] = $this->plan($shipId, $targetPlanetId, $escortIds, $stops);
        $ship = $ships[0];

        $this->stock->loadColonySupplies($port, $ship, $provisions);

        foreach ($ships as $member) {
            $this->leaveFleet($member);
        }

        $fleet = new Fleet(
            id: FleetId::generate(),
            player: $player,
            status: FleetStatus::DOCKED,
            originPlanet: $port,
        );
        $fleet->setColonyFlight(ColonyFlight::OUTBOUND);
        foreach ($ships as $member) {
            $fleet->attachShip($member);
        }
        // Getankt wird nur für den Hinweg: der Rest ginge mit dem Schiff verloren.
        $this->routes->launch($fleet, $route, $this->clock->now(), chosen: $stops !== null);

        $this->em->persist($fleet);
        $this->em->flush();

        return $fleet;
    }

    /**
     * T-294: Flugzeit und Grund einer Ablehnung, ohne etwas zu ändern. Prüft dasselbe wie der Start.
     *
     * @param list<ShipId> $escortIds
     */
    public function preview(ShipId $shipId, PlanetId $targetPlanetId, array $escortIds = []): ColonyFlightPreview
    {
        $flight = null;
        $route = null;
        $cause = null;
        $provisions = [];
        try {
            $ship = $this->shipRepository->find($shipId) ?? throw new ShipNotFoundException($shipId);
            $target = $this->planetRepository->find($targetPlanetId) ?? throw new PlanetNotFoundException($targetPlanetId);
            $provisions = $this->provisionsFor($target);
            $owner = $ship->getOwner();
            if ($owner !== null) {
                $escorts = array_filter(array_map($this->shipRepository->find(...), $escortIds));
                $flight = $this->planner->flight($ship->getPlanet(), $target, $owner, $this->speedOf([$ship, ...$escorts]));
            }
            [, , , $route] = $this->plan($shipId, $targetPlanetId, $escortIds);
        } catch (DomainException $e) {
            $cause = $e;
        }

        if ($route !== null) {
            return new ColonyFlightPreview($route->seconds(), $route->ticks(), $route->supplies(), null, $route->stops(), $provisions, cargoUse: $route->cargoUse, segments: $route->segments());
        }

        // Abgelehnt: die Werte des direkten Flugs.
        return new ColonyFlightPreview($flight?->seconds, $flight?->ticks(), $flight?->supplies(), $cause?->getMessage(), provisions: $provisions, cause: $cause, segments: $flight?->segments ?? []);
    }

    /**
     * T-332: Die Routen zur Wahl, nur versorgte, die schnellste zuerst. Wirft dieselben Ablehnungen wie der Start, ohne etwas zu ändern.
     *
     * @param list<ShipId> $escortIds
     *
     * @return non-empty-list<FlightRoute>
     */
    public function suggestions(ShipId $shipId, PlanetId $targetPlanetId, array $escortIds = []): array
    {
        [$ships, $port, $player, , , $toLoad, $target] = $this->plan($shipId, $targetPlanetId, $escortIds);
        $routes = $this->router->suggestions($ships, $port, $target, $player, $this->speedOf($ships), $toLoad);

        return array_values(array_filter($routes, function (FlightRoute $route) use ($ships, $port, $player, $toLoad): bool {
            try {
                $this->assertStocked($ships, $port, $player, $route, $toLoad);
            } catch (DomainException) {
                return false;
            }

            return true;
        }));
    }

    /**
     * Prüft alles vor der ersten Änderung.
     *
     * @param list<ShipId>        $escortIds
     * @param list<PlanetId>|null $stops
     *
     * @return array{non-empty-list<Ship>, Planet, Player, FlightRoute, array<string, int>, array<string, int>, Planet} Kolonieschiff und Begleiter,
     *         Abflugplanet, Spieler, Route, Vorräte und Material, was davon noch zu laden ist, Ziel
     */
    private function plan(ShipId $shipId, PlanetId $targetPlanetId, array $escortIds, ?array $stops = null): array
    {
        $ship = $this->shipRepository->find($shipId);
        if ($ship === null) {
            throw new ShipNotFoundException($shipId);
        }

        if ($ship->getType() !== ShipType::COLONY_SHIP) {
            throw new NotAColonyShipException($shipId, $ship->getType());
        }

        if (!$ship->isReady($this->clock->now())) {
            throw new ShipNotReadyException($shipId);
        }

        $port = $ship->getPlanet();
        $player = $ship->getOwner() ?? $port?->getPlayer();
        // Fremde Planeten geben nichts ab.
        if ($port === null || $player === null || !$port->isOwnedBy($player)) {
            throw new ColonyShipNotDockedException($shipId);
        }

        if ($this->tradeRouteRepository->findByShip($ship) !== null) {
            throw new ShipAlreadyBoundException($shipId);
        }

        $ships = [$ship, ...$this->escorts($escortIds, $port, $player)];
        foreach ($ships as $member) {
            if ($member->isUnderRepair($this->clock->now())) {
                throw new ShipUnderRepairException($member->getId());
            }
        }

        $target = $this->planetRepository->find($targetPlanetId);
        if ($target === null) {
            throw new PlanetNotFoundException($targetPlanetId);
        }
        $this->exploration->assertExplored($player, $target);

        if ($target->getPlayer() !== null) {
            throw new PlanetAlreadyClaimedException($targetPlanetId);
        }

        // T-307: Das Schiff selbst kann schon an einem Zwischenstopp warten, das zählt nicht.
        $flights = array_filter(
            $this->fleetRepository->findOutboundColonyFlights($player),
            static fn (Fleet $other): bool => !$other->getShips()->contains($ship),
        );
        foreach ($flights as $flight) {
            if ($flight->getDestination()?->getId()->equals($targetPlanetId) === true) {
                throw new ColonyFlightAlreadyUnderwayException($targetPlanetId);
            }
        }

        $cap = $this->planetCapCalculator->compute($player);
        $current = $this->planetCapCalculator->currentUsage($player) + count($flights);
        if ($current >= $cap) {
            throw new PlanetCapReachedException($current, $cap);
        }

        $provisions = $this->provisionsFor($target);
        $toLoad = [];
        foreach ($provisions as $resource => $amount) {
            $toLoad[$resource] = max(0, $amount - $ship->getColonySupply(ResourceType::from($resource)));
        }

        // T-307: notfalls über eigene Planeten. T-317: nur über solche, die das Schiff jetzt betanken können.
        if ($stops === null) {
            $route = $this->router->suppliedRoute($ships, $port, $target, $player, $this->speedOf($ships), reserved: $toLoad);
        } else {
            $places = $this->routes->ownStops($player, array_map(strval(...), $stops)) ?? throw new RouteUnavailableException();
            $route = $this->router->via($ships, $port, $places, $target, $player, $this->speedOf($ships), oneWay: true, supplied: true, reserved: $toLoad)
                ?? throw new RouteUnavailableException();
        }
        $this->assertStocked($ships, $port, $player, $route, $toLoad);

        $route = $this->tanks->withSupplyUse($ships, $port, $player, $route, $toLoad);

        return [$ships, $port, $player, $route, $provisions, $toLoad, $target];
    }

    /**
     * Ob der Abflugplanet Tank und Ladung für diese Route hat.
     *
     * @param non-empty-list<Ship> $ships
     * @param array<string, int>   $toLoad ResourceType-Wert => Menge für die Kolonie
     */
    private function assertStocked(array $ships, Planet $port, Player $player, FlightRoute $route, array $toLoad): void
    {
        $supplies = $route->first()->flight->supplies();
        $tankShortage = null;
        try {
            $this->tanks->assertCovered($ships, $port, $player, $supplies, laterCargo: $route->laterCargo);
        } catch (InsufficientShipSuppliesException $e) {
            // T-384: Fehlt auch den Siedlern etwas, nennt eine Ablehnung alles auf einmal.
            $tankShortage = $e;
        }
        $forTanks = $this->tanks->stockNeed($ships, $player, $supplies, laterCargo: $route->laterCargo);

        // Tank und Vorräte kommen aus demselben Bestand.
        $required = $toLoad;
        foreach ($forTanks as $resource => $amount) {
            $required[$resource] = ($required[$resource] ?? 0) + $amount;
        }
        $shortages = [];
        $needed = [];
        $settlersShort = false;
        foreach ($required as $resource => $amount) {
            $type = ResourceType::from($resource);
            $available = $port->getResourceAmount($type);
            if ($available >= $amount) {
                continue;
            }
            $shortages[] = [$type, $amount, $available];
            $needed[$resource] = $amount;
            $settlersShort = $settlersShort || ($toLoad[$resource] ?? 0) > 0;
        }
        if ($settlersShort) {
            throw new InsufficientColonyProvisionsException(...$shortages[0], tooSmall: $this->storageRoom->tooSmall($port, $needed), shortages: $shortages);
        }
        if ($tankShortage !== null) {
            throw $tankShortage;
        }
    }

    /**
     * T-328: Dürfen wie das Kolonieschiff in einer Flotte liegen, die sie dann verlassen.
     *
     * @param list<ShipId> $escortIds
     *
     * @return list<Ship>
     */
    private function escorts(array $escortIds, Planet $port, Player $player): array
    {
        $escorts = [];
        foreach ($escortIds as $id) {
            $escort = $this->shipRepository->find($id);
            [$refusal, $reason] = match (true) {
                $escort === null => [FleetRefusal::SHIP_NOT_FOUND, 'not found'],
                !$escort->getType()->isTransport() => [FleetRefusal::NOT_A_TRANSPORT, 'is not a transport, only transports escort a colony ship'],
                !$escort->isReady($this->clock->now()) => [FleetRefusal::SHIP_NOT_READY, 'is not ready (still under construction)'],
                $escort->getPlanet() === null => [FleetRefusal::SHIP_NOT_DOCKED, 'is not docked at any planet'],
                ($escort->getOwner() ?? $player) !== $player => [FleetRefusal::SHIP_NOT_AT_OWN_PLANET, 'belongs to another player'],
                $escort->getPlanet() !== $port => [FleetRefusal::DIFFERENT_PLANETS, 'is not at the planet of the colony ship'],
                default => [null, ''],
            };
            if ($refusal !== null) {
                throw new InvalidFleetCompositionException(sprintf('Ship "%s" %s', $id, $reason), $refusal, $id);
            }
            if ($this->tradeRouteRepository->findByShip($escort) !== null) {
                throw new ShipAlreadyBoundException($id);
            }
            $escorts[(string) $id] = $escort;
        }

        return array_values($escorts);
    }

    private function leaveFleet(Ship $ship): void
    {
        $fleet = $ship->getFleet();
        if ($fleet === null) {
            return;
        }
        $fleet->detachShip($ship);
        if ($fleet->getShips()->isEmpty()) {
            $this->em->remove($fleet);
        } elseif ($fleet->getColonyFlight() !== null && $fleet->getColonyShip() === null) {
            // Ein wartendes Kolonieschiff startet neu, seine alten Begleiter bleiben als normale Flotte am Stopp.
            $fleet->endRoute();
            $fleet->setColonyFlight(null);
        }
    }

    /** @param non-empty-list<Ship> $ships */
    private function speedOf(array $ships): float
    {
        return min(array_map(static fn (Ship $ship): float => $ship->getType()->getSpeed(), $ships));
    }

    /**
     * Vorräte: bemessen am Bevölkerungslimit des Ziels: die Kolonie wächst vom ersten Tick an.
     * Derselbe Bedarf je Tick wie in `PopulationConsumptionProcessor`.
     * T-361: Für eine Ruine wie für einen leeren Planeten: ihr Wohnraum höbe den Vorrat sonst über das, was ein Abflugplanet lagern kann.
     *
     * @return array<string, int> ResourceType-Wert => Menge
     */
    public function provisionsFor(Planet $target): array
    {
        $provisions = [];
        $people = $target->isRuin() ? Planet::BASE_POPULATION_CAP : $target->getPopulation()->getCap();
        foreach ($this->consumption->getSupplies($target->getType()) as $type) {
            $demand = $this->consumption->getDemandPerTick($type, $target->getType(), $people);
            $provisions[$type->value] = $demand * self::PROVISION_TICKS;
        }
        // T-338: Ohne Atemluft auch das Material für den Atmosphärenprozessor, Eisen gibt es dort oft nicht.
        $buildings = $target->getType()->hasBreathableAir()
            ? self::SUPPLY_BUILDINGS
            : [...self::SUPPLY_BUILDINGS, BuildingType::ATMOSPHERIC_PROCESSOR];
        foreach ($buildings as $building) {
            foreach ($this->buildingCosts->getCost($building)->resources as $resource => $amount) {
                $provisions[$resource] = ($provisions[$resource] ?? 0) + $amount;
            }
        }

        $provisions[ResourceType::IRON_ORE->value] += self::EXTRA_IRON + $this->extraIronFor($target->getType());

        return $provisions;
    }

    /** T-284: Wo die Versorger weniger tragen oder es kein Eisen gibt, braucht es mehr davon. */
    private function extraIronFor(PlanetType $type): int
    {
        return match ($type) {
            PlanetType::ICE, PlanetType::OCEAN => 100,
            PlanetType::GAS_GIANT => 200,
            PlanetType::DESERT => 400,
            PlanetType::TERRAN, PlanetType::BARREN, PlanetType::VOLCANIC => 0,
        };
    }
}
