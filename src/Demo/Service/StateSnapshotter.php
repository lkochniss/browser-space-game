<?php

declare(strict_types=1);

namespace App\Demo\Service;

use App\Common\Interface\ClockInterface;
use App\Discovery\Repository\PlayerSystemDiscoveryRepository;
use App\Fleet\Repository\FleetRepository;
use App\Fleet\Service\DriveService;
use App\Player\Model\Player;
use App\Probe\Model\Probe;
use App\Probe\Repository\ProbeRepository;
use App\Research\Repository\ActiveResearchRepository;
use App\Research\Repository\PlayerResearchRepository;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Ship\Repository\ShipRepository;
use App\SolarSystem\Model\SolarSystem;

/**
 * T-082d Vollständiger State-Snapshot eines Players für Action-Log.
 *
 * Format: array, JSON-serialisierbar. Enthält alle IDs + Timestamps damit
 * Wallclock-Mechaniken (finished_at, arrived_at) zur KI-Analyse erhalten bleiben.
 */
readonly class StateSnapshotter
{
    public function __construct(
        private ShipRepository $shipRepository,
        private FleetRepository $fleetRepository,
        private PlayerSystemDiscoveryRepository $discoveryRepository,
        private ProbeRepository $probeRepository,
        private PlayerResearchRepository $playerResearchRepository,
        private ActiveResearchRepository $activeResearchRepository,
        private ClockInterface $clock,
        private DriveService $drives,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshot(Player $player): array
    {
        $now = $this->clock->now();

        $planets = [];
        foreach ($player->getPlanets() as $planet) {
            $resources = [];
            foreach ($planet->getResources() as $r) {
                $resources[$r->getType()->value] = $r->getAmount();
            }

            $buildings = [];
            foreach ($planet->getBuildings() as $b) {
                $buildings[] = [
                    'id' => (string) $b->getId(),
                    'type' => $b->getType()->value,
                    'level' => $b->getLevel(),
                    'finished_at' => $b->getFinishedAt()?->format(\DateTimeInterface::ATOM),
                    'demolish_at' => $b->getDemolishAt()?->format(\DateTimeInterface::ATOM),
                    'ready' => $b->isReady($now),
                    'storage_kinds' => array_column($b->getStorageKinds(), 'value'),
                ];
            }

            $storage = [];
            foreach (StorageKind::cases() as $kind) {
                $storage[$kind->value] = [
                    'used' => $planet->getStorageVolumeUsed($kind),
                    'capacity' => $planet->getStorageVolumeCapacity($kind, $now),
                ];
            }

            $storageLimits = [];
            foreach (ResourceType::cases() as $type) {
                $storageLimits[$type->value] = $planet->getStorageLimitPercent($type);
            }

            $deposits = [];
            foreach ($planet->getResourceDeposits() as $d) {
                $deposits[] = [
                    'type' => $d->getResourceType()->value,
                    'amount' => $d->getAmount(),
                ];
            }

            $buildQueue = [];
            foreach ($planet->getBuildOrders() as $order) {
                $buildQueue[] = [
                    'id' => (string) $order->getId(),
                    'job' => $order->getJob()->value,
                    'type' => $order->getType()->value,
                    'building_id' => $order->findBuilding() === null ? null : (string) $order->findBuilding()->getId(),
                    'queued_at' => $order->getQueuedAt()->format(\DateTimeInterface::ATOM),
                ];
            }

            $pop = $planet->getPopulation();
            $planets[] = [
                'id' => (string) $planet->getId(),
                'type' => $planet->getType()->value,
                'size' => $planet->getSize()->value,
                'system' => $planet->getSolarSystem()?->getName(),
                'system_id' => (string) ($planet->getSolarSystem()?->getId() ?? ''),
                'resources' => $resources,
                'storage' => $storage,
                'storage_limits' => $storageLimits,
                'pop' => [
                    'total' => $pop->getTotal(),
                    'assigned' => $pop->getAssigned(),
                    'cap' => $pop->getCap(),
                ],
                'buildings' => $buildings,
                'build_queue' => $buildQueue,
                'deposits' => $deposits,
            ];
        }

        $ships = [];
        $drives = $this->drives->drivesOf($player);
        foreach ($player->getPlanets() as $planet) {
            foreach ($this->shipRepository->findByPlanet($planet) as $ship) {
                $cargo = [];
                foreach ($ship->getCargo()->getResources() as $resVal => $amount) {
                    $cargo[$resVal] = $amount;
                }
                $ships[] = [
                    'id' => (string) $ship->getId(),
                    'type' => $ship->getType()->value,
                    'planet_id' => (string) ($ship->getPlanet()?->getId() ?? ''),
                    'fleet_id' => (string) ($ship->getFleet()?->getId() ?? ''),
                    'finished_at' => $ship->getFinishedAt()?->format(\DateTimeInterface::ATOM),
                    'ready' => $ship->isReady($now),
                    'pop_assigned' => $ship->getPopulationAssigned(),
                    'cargo' => $cargo,
                    'cargo_pop' => $ship->getCargo()->getPopCount(),
                    'cargo_volume_capacity' => $ship->getCargoVolumeCapacity(),
                    'cargo_volume_used' => $ship->getCargoVolumeUsed(),
                    'range_ticks' => $drives->tankTicks($ship->getType()),
                    'supplies' => [
                        'water' => $ship->getSupply(ResourceType::WATER),
                        'food' => $ship->getSupply(ResourceType::FOOD),
                        'oxygen' => $ship->getSupply(ResourceType::OXYGEN),
                    ],
                    'colony_supplies' => $ship->getColonySupplies(),
                    'salvaging' => $ship->isSalvaging(),
                    'salvage_target' => $ship->getSalvageTargetPoiId(),
                    'salvage_resource' => $ship->getSalvageResourceType()?->value,
                    'shuttle_field' => $ship->getShuttleFieldId(),
                    'shuttle_planet' => $ship->getShuttlePlanetId(),
                    'salvage_last_tick' => $ship->getSalvageLastTickAt()?->format(\DateTimeInterface::ATOM),
                ];
            }
        }

        $fleets = [];
        foreach ($this->fleetRepository->findAll() as $f) {
            if (!$f->getPlayer()->getId()->equals($player->getId())) {
                continue;
            }
            $shipIds = [];
            foreach ($f->getShips() as $s) {
                $shipIds[] = (string) $s->getId();
            }
            $fleets[] = [
                'id' => (string) $f->getId(),
                'status' => $f->getStatus()->value,
                'origin_planet' => (string) ($f->getOriginPlanet()?->getId() ?? ''),
                'origin_rim' => $f->getOrigin() instanceof SolarSystem ? (string) $f->getOrigin()->getId() : '',
                'target_planet' => (string) ($f->getTargetPlanet()?->getId() ?? ''),
                'target_rim' => $f->getTarget() instanceof SolarSystem ? (string) $f->getTarget()->getId() : '',
                'route_destination' => (string) ($f->getRouteDestination()?->getId() ?? ''),
                'route_stops' => $f->getRouteStops(),
                'route_changed' => $f->isRouteChanged(),
                'return_supplies' => $f->getReturnSupplies(),
                'stranded_since' => $f->getStrandedSince()?->format(\DateTimeInterface::ATOM),
                'colony_flight' => $f->getColonyFlight()?->value,
                'arrived_at' => $f->getArrivedAt()?->format(\DateTimeInterface::ATOM),
                'ship_ids' => $shipIds,
            ];
        }

        $discoveries = $this->discoveryRepository->findByPlayer($player);
        $discoveredIds = $exploredIds = [];
        foreach ($discoveries as $d) {
            $discoveredIds[] = (string) $d->getSolarSystem()->getId();
            if ($d->isExplored()) {
                $exploredIds[] = (string) $d->getSolarSystem()->getId();
            }
        }

        $researchLevels = [];
        foreach ($this->playerResearchRepository->findByPlayer($player) as $r) {
            $researchLevels[$r->getNodeSlug()] = $r->getLevel();
        }
        $activeResearch = null;
        $active = $this->activeResearchRepository->findActiveForPlayer($player);
        if ($active !== null) {
            $activeResearch = [
                'node_slug' => $active->getNodeSlug(),
                'target_level' => $active->getTargetLevel(),
                'started_at' => $active->getStartedAt()->format(\DateTimeInterface::ATOM),
                'finished_at' => $active->getFinishedAt()->format(\DateTimeInterface::ATOM),
            ];
        }

        return [
            'clock_now' => $now->format(\DateTimeInterface::ATOM),
            'player_id' => (string) $player->getId(),
            'planets' => $planets,
            'ships' => $ships,
            'fleets' => $fleets,
            'discovered_system_ids' => $discoveredIds,
            'explored_system_ids' => $exploredIds,
            'probes' => array_map(static fn (Probe $probe): array => [
                'id' => (string) $probe->getId(),
                'type' => $probe->getType()->value,
                'planet' => (string) ($probe->getPlanet()?->getId() ?? ''),
                'finished_at' => $probe->getFinishedAt()?->format(\DateTimeInterface::ATOM),
                'target_system' => (string) ($probe->getTargetSystem()?->getId() ?? ''),
                'arrives_at' => $probe->getArrivesAt()?->format(\DateTimeInterface::ATOM),
            ], $this->probeRepository->findOwnedBy($player)),
            'research_levels' => $researchLevels,
            'active_research' => $activeResearch,
        ];
    }
}
