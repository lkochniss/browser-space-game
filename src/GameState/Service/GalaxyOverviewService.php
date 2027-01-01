<?php

declare(strict_types=1);

namespace App\GameState\Service;

use App\Common\Interface\ClockInterface;
use App\Discovery\Repository\PlayerSystemDiscoveryRepository;
use App\Discovery\Service\SystemExplorationService;
use App\Fleet\Repository\FleetRepository;
use App\Fleet\ValueObject\FlightRoute;
use App\GameState\ValueObject\ColonyPreview;
use App\GameState\ValueObject\ColonyProvision;
use App\GameState\ValueObject\FlightPreview;
use App\GameState\ValueObject\FlightTargets;
use App\GameState\ValueObject\GalaxyOverview;
use App\GameState\ValueObject\GalaxyPlanet;
use App\GameState\ValueObject\GalaxySystem;
use App\GameState\ValueObject\HomeDistance;
use App\GameState\ValueObject\ObjectLabel;
use App\Planet\Model\Planet;
use App\Planet\Service\ColonizePlanetCommandService;
use App\Player\Model\Player;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\Repository\ShipRepository;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\Repository\SolarSystemRepository;
use App\SolarSystem\ValueObject\ClusterKind;

/**
 * T-316: Entdeckte Systeme, Kolonieschiffe und Kolonieflüge eines Spielers für die Anzeige. Nur lesend.
 */
readonly class GalaxyOverviewService
{
    public function __construct(
        private SolarSystemRepository $systems,
        private PlayerSystemDiscoveryRepository $discoveries,
        private ShipRepository $ships,
        private FleetRepository $fleets,
        private FleetOverviewService $fleetOverview,
        private ColonizePlanetCommandService $colonize,
        private SystemExplorationService $exploration,
        private ProbeOverviewService $probes,
        private RefusalText $refusals,
        private ClockInterface $clock,
        private SalvageOverviewService $salvage,
        private NestOverviewService $nests,
    ) {
    }

    public function forPlayer(Player $player): GalaxyOverview
    {
        $systems = $this->discoveredSystems($player);

        $ready = [];
        $ports = [];
        $transports = [];
        $other = [];
        foreach ($this->ships->findOwnedBy($player) as $ship) {
            if ($ship->getType()->isTransport() && $ship->isReady($this->clock->now()) && $ship->getPlanet()?->isOwnedBy($player) === true) {
                $transports[] = $ship;
            }
            if ($ship->getType() !== ShipType::COLONY_SHIP) {
                continue;
            }
            // Dieselbe Auswahl wie `Colonize Planet` der Konsole.
            if ($ship->isReady($this->clock->now()) && $ship->getPlanet()?->isOwnedBy($player) === true) {
                $ports[(string) $ship->getPlanet()->getId()] = true;
                $ready[] = $this->fleetOverview->forShip($ship, $player);
            } elseif ($ship->getFleet()?->getColonyFlight() === null) {
                $other[] = $this->fleetOverview->forShip($ship, $player);
            }
        }

        $escorts = [];
        foreach ($transports as $ship) {
            if (isset($ports[(string) $ship->getPlanet()->getId()])) {
                $escorts[] = $this->fleetOverview->forShip($ship, $player);
            }
        }

        $flights = [];
        foreach ($this->fleets->findBy(['player' => $player], ['id' => 'ASC']) as $fleet) {
            if ($fleet->getColonyFlight() !== null) {
                $flights[] = $this->fleetOverview->forFleet($fleet);
            }
        }

        // T-370: Nur was ein Teleskop finden kann, Außencluster anderer Spieler nicht.
        $unknown = count($this->systems->findInStartClusters())
            - count(array_filter($systems, static fn (GalaxySystem $system): bool => $system->cluster === ClusterKind::START));

        return new GalaxyOverview(
            $systems, $unknown, $ready, $other, $flights, self::freePlanets($systems), $escorts,
            array_map($this->probes->status(...), $this->probes->probes($player)),
            $this->probes->yards($player),
        );
    }

    /**
     * T-384: Was eine Kolonie auf einem freien Planeten mitbringen muss (ohne Tankfüllung) und was die Heimat davon hat,
     * auch ohne Kolonieschiff. Ändert nichts.
     *
     * @return list<ColonyProvision>
     */
    public function colonyDemand(Player $player, Planet $target): array
    {
        if ($target->getPlayer() !== null || !$this->isVisible($player, $target)) {
            return [];
        }
        $home = null;
        foreach ($player->getPlanets() as $planet) {
            $home = $planet->isHomePlanet() ? $planet : $home;
        }

        $demand = [];
        foreach ($this->colonize->provisionsFor($target) as $resource => $amount) {
            $type = ResourceType::from($resource);
            $demand[] = new ColonyProvision($type->getLabel(), $amount, 0, $home?->getResourceAmount($type) ?? 0);
        }

        return $demand;
    }

    /** T-363: Planeten nicht erkundeter Systeme sind unsichtbar, wie in `Galaxie` der Konsole. */
    public function isVisible(Player $player, Planet $planet): bool
    {
        $system = $planet->getSolarSystem();

        return $system !== null && $this->exploration->isExplored($player, $system);
    }

    /**
     * Ändert nichts.
     *
     * @param list<ShipId> $escortIds
     */
    public function colonyPreview(Ship $ship, Planet $target, array $escortIds = []): ColonyPreview
    {
        $preview = $this->colonize->preview($ship->getId(), $target->getId(), $escortIds);

        // T-316: das Schiff kann auf einem fremden Planeten liegen, dessen Lager geht den Spieler nichts an.
        $owner = $ship->getOwner();
        $origin = $ship->getPlanet();
        $origin = $origin?->isOwnedBy($owner) === true ? $origin : null;

        $provisions = [];
        foreach ($preview->provisions as $resource => $amount) {
            $type = ResourceType::from($resource);
            $provisions[] = new ColonyProvision(
                $type->getLabel(),
                $amount,
                $ship->getColonySupply($type),
                $origin?->getResourceAmount($type) ?? 0,
            );
        }

        $routes = $preview->cause !== null ? [] : array_map(
            fn (FlightRoute $route): FlightPreview => $this->fleetOverview->flightPreview($owner, $route),
            $this->colonize->suggestions($ship->getId(), $target->getId(), $escortIds),
        );

        return new ColonyPreview(
            $routes,
            $preview->cause === null ? null : $this->refusals->for($preview->cause),
            $provisions,
        );
    }

    /** @return list<GalaxySystem> */
    private function discoveredSystems(Player $player): array
    {
        $distance = HomeDistance::of($player);
        $systems = $explored = $this->exploration->exploredSystems($player);
        foreach ($this->discoveries->findByPlayer($player) as $discovery) {
            $systems[(string) $discovery->getSolarSystem()->getId()] = $discovery->getSolarSystem();
        }
        $underway = [];
        foreach ($this->probes->probes($player) as $probe) {
            if ($probe->isLaunched()) {
                $underway[(string) $probe->getTargetSystem()->getId()] = $this->probes->status($probe);
            }
        }
        $ready = $this->probes->readyProbes($player);
        usort($systems, static fn (SolarSystem $a, SolarSystem $b): int => [$a->getCluster() === ClusterKind::OUTER, $distance->steps($a) ?? PHP_INT_MAX, $a->getName()]
            <=> [$b->getCluster() === ClusterKind::OUTER, $distance->steps($b) ?? PHP_INT_MAX, $b->getName()]);

        return array_map(function (SolarSystem $system) use ($player, $distance, $explored, $underway, $ready): GalaxySystem {
            $id = (string) $system->getId();
            if (!isset($explored[$id])) {
                $probe = $underway[$id] ?? null;

                return new GalaxySystem($id, $system->getName(), $distance->label($system), [], false, $probe, $probe === null ? $this->probes->launchChoices($ready, $system) : [], $system->getCluster());
            }
            $planets = [];
            foreach ($system->getPlanets() as $planet) {
                $planets[] = new GalaxyPlanet((string) $planet->getId(), ObjectLabel::planetInSystem($planet), match (true) {
                    $planet->isOwnedBy($player) => 'own',
                    $planet->getPlayer() === null => 'free',
                    default => 'foreign',
                }, match (true) {
                    $planet->isOwnedBy($player) => 'eigen',
                    $planet->getPlayer() === null => ObjectLabel::free($planet),
                    default => 'fremd',
                }, $this->colonyDemand($player, $planet));
            }
            usort($planets, static fn (GalaxyPlanet $a, GalaxyPlanet $b): int => $a->label <=> $b->label);

            return new GalaxySystem($id, $system->getName(), $distance->label($system), $planets, cluster: $system->getCluster(), fields: $this->salvage->fieldsOf($system), nests: $this->nests->nestsOf($player, $system));
        }, $systems);
    }

    /**
     * @param list<GalaxySystem> $systems
     *
     * @return list<FlightTargets>
     */
    private static function freePlanets(array $systems): array
    {
        $targets = [];
        foreach ($systems as $system) {
            $free = [];
            foreach ($system->planets as $planet) {
                if ($planet->isFree()) {
                    $free[$planet->id] = $planet->ownerLabel === 'frei' ? $planet->label : sprintf('%s (%s)', $planet->label, $planet->ownerLabel);
                }
            }
            if ($free !== []) {
                $targets[] = new FlightTargets($system->distance === null ? $system->name : sprintf('%s (%s)', $system->name, $system->distance), $free);
            }
        }

        return $targets;
    }
}
