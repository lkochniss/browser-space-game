<?php

declare(strict_types=1);

namespace App\GameState\Service;

use App\Common\Interface\ClockInterface;
use App\Discovery\Repository\PlayerSystemDiscoveryRepository;
use App\Fleet\Repository\FleetRepository;
use App\Fleet\ValueObject\FlightSegment;
use App\GameState\ValueObject\ColonyPreview;
use App\GameState\ValueObject\ColonyProvision;
use App\GameState\ValueObject\DurationLabel;
use App\GameState\ValueObject\FlightPreview;
use App\GameState\ValueObject\FlightSegmentView;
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
        private RefusalText $refusals,
        private ClockInterface $clock,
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

        return new GalaxyOverview($systems, $this->systems->count([]) - count($systems), $ready, $other, $flights, self::freePlanets($systems), $escorts);
    }

    /** Planeten unentdeckter Systeme sind unsichtbar, wie in `Galaxy Overview` der Konsole. */
    public function isVisible(Player $player, Planet $planet): bool
    {
        $system = $planet->getSolarSystem();

        return $system !== null && $this->discoveries->isDiscovered($player, $system);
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

        return new ColonyPreview(
            $preview->cause !== null ? null : new FlightPreview(
                DurationLabel::fromSeconds((int) $preview->durationSeconds),
                (int) $preview->ticks,
                (int) $preview->supplies,
                array_map(ObjectLabel::planet(...), $preview->stops),
                FleetOverviewService::byLabel($preview->cargoUse),
                segments: array_map(
                    fn (FlightSegment $segment): FlightSegmentView => FlightSegmentView::of(
                        $segment,
                        !$segment->to instanceof SolarSystem || ($owner !== null && $this->discoveries->isDiscovered($owner, $segment->to)),
                    ),
                    $preview->segments,
                ),
            ),
            $preview->cause === null ? null : $this->refusals->for($preview->cause),
            $provisions,
        );
    }

    /** @return list<GalaxySystem> */
    private function discoveredSystems(Player $player): array
    {
        $distance = HomeDistance::of($player);
        $systems = [];
        foreach ($this->discoveries->findByPlayer($player) as $discovery) {
            $systems[] = $discovery->getSolarSystem();
        }
        usort($systems, static fn (SolarSystem $a, SolarSystem $b): int => [$distance->steps($a) ?? PHP_INT_MAX, $a->getName()]
            <=> [$distance->steps($b) ?? PHP_INT_MAX, $b->getName()]);

        return array_map(static function (SolarSystem $system) use ($player, $distance): GalaxySystem {
            $planets = [];
            foreach ($system->getPlanets() as $planet) {
                $planets[] = new GalaxyPlanet((string) $planet->getId(), ObjectLabel::planetInSystem($planet), match (true) {
                    $planet->isOwnedBy($player) => 'own',
                    $planet->getPlayer() === null => 'free',
                    default => 'foreign',
                });
            }
            usort($planets, static fn (GalaxyPlanet $a, GalaxyPlanet $b): int => $a->label <=> $b->label);

            return new GalaxySystem((string) $system->getId(), $system->getName(), $distance->label($system), $planets);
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
                    $free[$planet->id] = $planet->label;
                }
            }
            if ($free !== []) {
                $targets[] = new FlightTargets($system->distance === null ? $system->name : sprintf('%s (%s)', $system->name, $system->distance), $free);
            }
        }

        return $targets;
    }
}
