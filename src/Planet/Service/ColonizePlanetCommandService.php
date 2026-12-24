<?php

declare(strict_types=1);

namespace App\Planet\Service;

use App\Building\Service\BuildingCostConfig;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\ClockInterface;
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
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetType;
use App\Resource\Service\PopulationConsumptionConfig;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Repository\ShipRepository;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-014 Kolonisation: COLONY_SHIP wird beim Kolonisieren verbraucht (User-Decision).
 *
 * Ablauf:
 * - Schiff existiert + ist COLONY_SHIP + isReady (Wallclock fertig)
 * - Schiff liegt an einem Planeten mit Player
 * - Target-Planet existiert + ist NICHT geclaimt
 * - T-101: Player hat Planet-Cap nicht erreicht
 * - T-227: der Heimatplanet des Schiffs gibt Wasser und Nahrung für PROVISION_TICKS Ticks
 *   und das Baumaterial der SUPPLY_BUILDINGS ab
 * - T-284: dazu Zusatzeisen, je nach Planetentyp des Ziels
 * - Pop-Transfer: der Heimatplanet (ship.homePlanet) verliert die gebundene Pop, Target erhält sie (T-213)
 * - Player claimt Target-Planet
 * - Schiff wird gelöscht
 *
 * Out-of-Scope: Erkundungs-Check (T-087), Movement-Time (T-017),
 * Planet-Abandon (T-101b Folge).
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
        private ClockInterface $clock,
        private PlayerPlanetCapCalculator $planetCapCalculator,
        private StockLedger $stock,
        private PopulationConsumptionConfig $consumption,
        private BuildingCostConfig $buildingCosts,
    ) {
    }

    public function __invoke(ShipId $shipId, PlanetId $targetPlanetId): Planet
    {
        $ship = $this->shipRepository->find($shipId);
        if ($ship === null) {
            throw new ShipNotFoundException($shipId);
        }

        if ($ship->getType() !== ShipType::COLONY_SHIP) {
            throw new NotAColonyShipException($shipId, $ship->getType());
        }

        $now = $this->clock->now();
        if (!$ship->isReady($now)) {
            throw new ShipNotReadyException($shipId);
        }

        $dockedPlanet = $ship->getPlanet();
        if ($dockedPlanet === null) {
            throw new ColonyShipNotDockedException($shipId);
        }

        $player = $dockedPlanet->getPlayer();
        if ($player === null) {
            // Liegeplatz ohne Player: gleicher Fehler wie "Schiff ist nicht angedockt".
            throw new ColonyShipNotDockedException($shipId);
        }

        $targetPlanet = $this->planetRepository->find($targetPlanetId);
        if ($targetPlanet === null) {
            throw new PlanetNotFoundException($targetPlanetId);
        }

        if ($targetPlanet->getPlayer() !== null) {
            throw new PlanetAlreadyClaimedException($targetPlanetId);
        }

        // T-101: Planet-Cap-Check (vor Pop-Transfer + Ship-Remove → State-Sicherheit)
        $cap = $this->planetCapCalculator->compute($player);
        $current = $this->planetCapCalculator->currentUsage($player);
        if ($current >= $cap) {
            throw new PlanetCapReachedException($current, $cap);
        }

        // T-227: Vorräte und Baumaterial vom Heimatplaneten, nicht erzeugt, sonst gäbe es Gratis-Bestand.
        // Geprüft vor jeder Änderung.
        $source = $ship->getHomePlanet() ?? $dockedPlanet;
        $provisions = $this->provisionsFor($targetPlanet);
        foreach ($provisions as $resource => $required) {
            $type = ResourceType::from($resource);
            $available = $source->getResourceAmount($type);
            if ($available < $required) {
                throw new InsufficientColonyProvisionsException($type, $required, $available);
            }
        }
        $this->stock->transfer($source, $targetPlanet, $provisions, $now);

        // Target: Player claimt, Besatzung und Passagiere ziehen vom Heimatplaneten um.
        $player->claimPlanet($targetPlanet);
        $this->stock->settleShipPopulation($ship, $targetPlanet);

        // T-150: Bubble-Exit-Trigger — ab dem 2. Planeten endet die Tutorial-Phase.
        if ($player->getPlanets()->count() >= 2) {
            $player->exitBubble();
        }

        // T-096: Lifetime-Counter
        $player->recordPlanetColonized();

        $this->em->remove($ship);
        $this->em->flush();

        return $targetPlanet;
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
