<?php

declare(strict_types=1);

namespace App\Planet\Service;

use App\Building\Service\BuildingCostConfig;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\ClockInterface;
use App\Fleet\Model\Fleet;
use App\Fleet\Repository\FleetRepository;
use App\Fleet\Service\FleetRouteService;
use App\Fleet\Service\FlightPlanner;
use App\Fleet\Service\FlightRouter;
use App\Fleet\ValueObject\ColonyFlight;
use App\Fleet\ValueObject\FleetId;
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
use App\Planet\ValueObject\StorageTooSmall;
use App\Player\Model\Player;
use App\Resource\Service\PopulationConsumptionConfig;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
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
 * - Ziel existiert, ist frei und noch nicht Ziel eines eigenen Kolonieflugs
 * - T-101: Planeten-Limit, Kolonieschiffe auf dem Hinweg zählen mit
 * - anderes System: Forschung `ftl_hyperdrive` und Ziel in Sprungweite (T-295); der Tank muss nur für den Hinweg reichen
 * - T-317: jeder Zwischenstopp hat beim Start genug zum Nachtanken
 * - T-227, T-284, T-320: der Abflugplanet gibt Wasser und Nahrung für PROVISION_TICKS Ticks, das Baumaterial der
 *   SUPPLY_BUILDINGS und Zusatzeisen ab. Was nach einem Abbruch noch an Bord ist, zählt mit
 *
 * Out-of-Scope: Erkundungs-Check (T-087), Planet-Abandon (T-101b Folge).
 */
readonly class ColonizePlanetCommandService
{
    /** T-227, T-320: Für so viele Ticks (2 Tage) nimmt das Schiff Wasser und Nahrung mit. */
    private const PROVISION_TICKS = 192;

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
        private StockLedger $stock,
        private PopulationConsumptionConfig $consumption,
        private BuildingCostConfig $buildingCosts,
    ) {
    }

    public function __invoke(ShipId $shipId, PlanetId $targetPlanetId): Fleet
    {
        [$ship, $port, $player, $route, $provisions] = $this->plan($shipId, $targetPlanetId);

        $this->stock->loadColonySupplies($port, $ship, $provisions);

        $previous = $ship->getFleet();
        if ($previous !== null) {
            $previous->detachShip($ship);
            if ($previous->getShips()->isEmpty()) {
                $this->em->remove($previous);
            }
        }

        $fleet = new Fleet(
            id: FleetId::generate(),
            player: $player,
            status: FleetStatus::DOCKED,
            originPlanet: $port,
        );
        $fleet->setColonyFlight(ColonyFlight::OUTBOUND);
        $fleet->attachShip($ship);
        // Getankt wird nur für den Hinweg: der Rest ginge mit dem Schiff verloren.
        $this->routes->launch($fleet, $route, $this->clock->now());

        $this->em->persist($fleet);
        $this->em->flush();

        return $fleet;
    }

    /**
     * T-294: Flugzeit und Grund einer Ablehnung, ohne etwas zu ändern. Prüft dasselbe wie der Start.
     */
    public function preview(ShipId $shipId, PlanetId $targetPlanetId): ColonyFlightPreview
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
                $flight = $this->planner->flight($ship->getPlanet(), $target, $owner, $ship->getType()->getSpeed());
            }
            [, , , $route] = $this->plan($shipId, $targetPlanetId);
        } catch (DomainException $e) {
            $cause = $e;
        }

        if ($route !== null) {
            return new ColonyFlightPreview($route->seconds(), $route->ticks(), $route->supplies(), null, $route->stops(), $provisions);
        }

        // Abgelehnt: die Werte des direkten Flugs.
        return new ColonyFlightPreview($flight?->seconds, $flight?->ticks(), $flight?->supplies(), $cause?->getMessage(), provisions: $provisions, cause: $cause);
    }

    /**
     * Prüft alles vor der ersten Änderung.
     *
     * @return array{Ship, Planet, Player, FlightRoute, array<string, int>} Schiff, Abflugplanet, Spieler, Route, Vorräte und Material
     */
    private function plan(ShipId $shipId, PlanetId $targetPlanetId): array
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

        $target = $this->planetRepository->find($targetPlanetId);
        if ($target === null) {
            throw new PlanetNotFoundException($targetPlanetId);
        }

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
        $route = $this->router->suppliedRoute($ship, $port, $target, $player, $ship->getType()->getSpeed(), reserved: $toLoad);
        $supplies = $route->first()->flight->supplies();
        $this->tanks->assertCovered([$ship], $port, $player, $supplies);

        $short = null;
        $tooSmall = [];
        foreach ($toLoad as $resource => $amount) {
            $type = ResourceType::from($resource);
            // Tank und Vorräte kommen aus demselben Bestand.
            $forTank = in_array($type, Ship::TANK_RESOURCES, true) ? max(0, $supplies - $ship->getSupply($type)) : 0;
            $required = $amount + $forTank;
            $available = $port->getResourceAmount($type);
            if ($available >= $required) {
                continue;
            }
            $short ??= [$type, $required, $available];
            $storable = $port->getStorageCapacityQuantity($type, $this->clock->now());
            if ($storable < $required) {
                $tooSmall[] = new StorageTooSmall($type, $required, $storable);
            }
        }
        if ($short !== null) {
            throw new InsufficientColonyProvisionsException(...$short, tooSmall: $tooSmall);
        }

        return [$ship, $port, $player, $route, $provisions];
    }

    /**
     * Vorräte: bemessen am Bevölkerungslimit des Ziels: die Kolonie wächst vom ersten Tick an.
     * Gerechnet wie in `PopulationConsumptionProcessor`.
     *
     * @return array<string, int> ResourceType-Wert => Menge
     */
    private function provisionsFor(Planet $target): array
    {
        $provisions = [];
        foreach ([ResourceType::WATER, ResourceType::FOOD] as $type) {
            $perCapita = $this->consumption->getPerCapita($type)
                * $target->getType()->getConsumptionMultiplier($type);
            $provisions[$type->value] = (int) ceil($target->getPopulation()->getCap() * $perCapita)
                * self::PROVISION_TICKS;
        }
        foreach (self::SUPPLY_BUILDINGS as $building) {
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
