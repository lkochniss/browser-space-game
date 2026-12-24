<?php

declare(strict_types=1);

namespace App\Planet\Service;

use App\Building\Service\BuildingCostConfig;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\ClockInterface;
use App\Fleet\Model\Fleet;
use App\Fleet\Repository\FleetRepository;
use App\Fleet\Service\FlightPlanner;
use App\Fleet\ValueObject\ColonyFlight;
use App\Fleet\ValueObject\FleetId;
use App\Fleet\ValueObject\FleetStatus;
use App\Fleet\ValueObject\FlightPlan;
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
 * - T-227, T-284: der Abflugplanet gibt Wasser und Nahrung für PROVISION_TICKS Ticks, das Baumaterial der
 *   SUPPLY_BUILDINGS und Zusatzeisen ab. Was nach einem Abbruch noch an Bord ist, zählt mit
 *
 * Out-of-Scope: Erkundungs-Check (T-087), Planet-Abandon (T-101b Folge).
 */
readonly class ColonizePlanetCommandService
{
    /** T-227: So lange reichen die mitgebrachten Vorräte mindestens. */
    private const PROVISION_TICKS = 96;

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
        private ShipTankService $tanks,
        private StockLedger $stock,
        private PopulationConsumptionConfig $consumption,
        private BuildingCostConfig $buildingCosts,
    ) {
    }

    public function __invoke(ShipId $shipId, PlanetId $targetPlanetId): Fleet
    {
        [$ship, $port, $player, $target, $flight, $provisions] = $this->plan($shipId, $targetPlanetId);

        $this->stock->loadColonySupplies($port, $ship, $provisions);
        // Nur für den Hinweg: der Rest ginge mit dem Schiff verloren.
        $this->tanks->fillForFlight([$ship], $port, $player, $flight->supplies());

        $previous = $ship->getFleet();
        if ($previous !== null) {
            $previous->detachShip($ship);
            if ($previous->getShips()->isEmpty()) {
                $this->em->remove($previous);
            }
        }

        $now = $this->clock->now();
        $fleet = new Fleet(
            id: FleetId::generate(),
            player: $player,
            status: FleetStatus::IN_TRANSIT,
            originPlanet: $port,
            targetPlanet: $target,
            departedAt: $now,
            arrivedAt: $now->modify(sprintf('+%d seconds', $flight->seconds)),
        );
        $fleet->setColonyFlight(ColonyFlight::OUTBOUND);
        $fleet->setConsumptionPermille($flight->permillePerFlownTick());
        $fleet->setLastOwnPlanet($port);
        $fleet->attachShip($ship);
        $ship->setPlanet(null);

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
        $blocker = null;
        try {
            $ship = $this->shipRepository->find($shipId) ?? throw new ShipNotFoundException($shipId);
            $target = $this->planetRepository->find($targetPlanetId) ?? throw new PlanetNotFoundException($targetPlanetId);
            $owner = $ship->getOwner();
            if ($owner !== null) {
                $flight = $this->planner->flight($ship->getPlanet(), $target, $owner, $ship->getType()->getSpeed());
            }
            $this->plan($shipId, $targetPlanetId);
        } catch (DomainException $e) {
            $blocker = $e->getMessage();
        }

        return new ColonyFlightPreview($flight?->seconds, $flight?->ticks(), $flight?->supplies(), $blocker);
    }

    /**
     * Prüft alles vor der ersten Änderung.
     *
     * @return array{Ship, Planet, Player, Planet, FlightPlan, array<string, int>} Schiff, Abflugplanet, Spieler, Ziel, Flug, Vorräte und Material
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

        $flights = $this->fleetRepository->findOutboundColonyFlights($player);
        foreach ($flights as $flight) {
            if ($flight->getTargetPlanet()?->getId()->equals($targetPlanetId) === true) {
                throw new ColonyFlightAlreadyUnderwayException($targetPlanetId);
            }
        }

        $cap = $this->planetCapCalculator->compute($player);
        $current = $this->planetCapCalculator->currentUsage($player) + count($flights);
        if ($current >= $cap) {
            throw new PlanetCapReachedException($current, $cap);
        }

        $flight = $this->planner->flight($port, $target, $player, $ship->getType()->getSpeed());
        $this->planner->assertInJumpRange($port, $target, $player);
        $supplies = $flight->supplies();
        $this->tanks->assertCovered([$ship], $port, $player, $supplies);

        $provisions = $this->provisionsFor($target);
        foreach ($provisions as $resource => $amount) {
            $type = ResourceType::from($resource);
            // Tank und Vorräte kommen aus demselben Bestand.
            $forTank = in_array($type, Ship::TANK_RESOURCES, true) ? max(0, $supplies - $ship->getSupply($type)) : 0;
            $required = max(0, $amount - $ship->getColonySupply($type)) + $forTank;
            $available = $port->getResourceAmount($type);
            if ($available < $required) {
                throw new InsufficientColonyProvisionsException($type, $required, $available);
            }
        }

        return [$ship, $port, $player, $target, $flight, $provisions];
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
