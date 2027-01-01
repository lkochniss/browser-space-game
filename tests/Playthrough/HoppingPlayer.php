<?php

declare(strict_types=1);

namespace App\Tests\Playthrough;

use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandInterface;
use App\Fleet\Command\CreateFleetCommand;
use App\Fleet\Command\MoveFleetCommand;
use App\Fleet\Exception\StopoverSuppliesMissingException;
use App\Fleet\Service\FlightRouter;
use App\Fleet\Service\MoveFleetCommandService;
use App\Fleet\ValueObject\ColonyFlight;
use App\Fleet\ValueObject\FlightRoute;
use App\Planet\Command\ColonizePlanetCommand;
use App\Planet\Exception\InsufficientColonyProvisionsException;
use App\Planet\Model\Planet;
use App\Planet\Service\ColonizePlanetCommandService;
use App\Resource\Service\PopulationConsumptionConfig;
use App\Resource\Service\ResourceVolumeConfig;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Ship\Command\LoadCargoCommand;
use App\Ship\Command\UnloadCargoCommand;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use DomainException;

/** Settles the home system, then S1, S3 and S4. S2 stays free, or S4 would not need two hops. */
class HoppingPlayer extends ScriptPlayer
{
    private const SYSTEMS = ['S0', 'S1', 'S3', 'S4'];

    /** Water, food and oxygen each, as much as a small transport holds. */
    private const ESCORT_CARGO = 80;

    /** Scenario C takes at most so many transports along. */
    private const MAX_TRANSPORTS = 3;

    public function __construct(Game $game, Journal $journal, private readonly Scenario $scenario)
    {
        parent::__construct($game, $journal);
    }

    protected function targets(): array
    {
        $underway = [];
        foreach ($this->game->fleets() as $fleet) {
            if ($fleet->getColonyFlight() === ColonyFlight::OUTBOUND) {
                $underway[] = $fleet->getDestination();
            }
        }
        foreach ($this->game->systems() as $steps => $system) {
            if (!in_array('S' . $steps, self::SYSTEMS, true)) {
                continue;
            }
            $free = $this->freePlanets($system, $underway);
            if ($free !== []) {
                return $steps === 0 || ($this->game->level('ftl_hyperdrive') > 0 && $this->game->isExplored($system)) ? $free : [];
            }
        }

        return [];
    }

    protected function wantsToExplore(int $steps): bool
    {
        return in_array('S' . $steps, self::SYSTEMS, true);
    }

    protected function reserve(): void
    {
        $ship = $this->colonyShip();
        $stop = $ship?->getFleet()?->getDestination() ?? $ship?->getPlanet();
        $target = $this->targets()[0] ?? null;
        if ($ship === null || $target === null || !$stop instanceof Planet || $stop->isHomePlanet()) {
            return;
        }
        $provisions = $this->provisions($ship, $target);
        $isStocked = $this->buildings($stop, BuildingType::ATMOSPHERIC_PROCESSOR) !== [];
        foreach (Ship::TANK_RESOURCES as $type) {
            $isStocked = $isStocked && $stop->getResourceAmount($type) >= ($provisions[$type->value] ?? 0) + (int) $this->direct($ship, $stop, $target)?->supplies();
        }
        // While water, food or oxygen are short, the colony spends its iron on them, else the ship would wait forever.
        if ($isStocked || !$this->hasIronMine($stop)) {
            $this->save($stop, $provisions);
        }
    }

    protected function colonize(): iterable
    {
        $home = $this->game->home();
        $target = $this->targets()[0] ?? null;
        if ($target === null) {
            if ($this->outbound() === 0) {
                $this->blocked($home, 'Kein Ziel', $this->game->level('ftl_hyperdrive') > 0 ? 'System nicht erkundet' : 'Hyperantrieb fehlt', [], 0);
            }

            return;
        }
        $ship = $this->colonyShip();
        if ($ship === null) {
            yield $this->buildShip($home, ShipType::COLONY_SHIP);

            return;
        }
        if (!$ship->isReady($this->game->now()) || $ship->getPlanet() === null) {
            $this->blocked($home, 'Kolonieschiff', $ship->getPlanet() === null ? 'Flug von Hand' : 'im Bau', [], 0);

            return;
        }

        // The colony under the waiting ship died out: nothing starts from a ruin, so fly home.
        if ($ship->getPlanet()->getPlayer() === null && $ship->getFleet() !== null) {
            yield $this->move($ship, $home);

            return;
        }

        $goal = $this->game->systemLabel($target);
        if (in_array($this->scenario, [Scenario::ALONE, Scenario::STARGATE], true) || !$this->journal->has('S1') || in_array($goal, ['S0', 'S1'], true)) {
            yield from $this->launch($ship, $target);
        } elseif ($this->scenario === Scenario::ESCORTED) {
            yield from $this->launchEscorted($ship, $target);
        } else {
            yield from $this->flyByHand($ship, $target);
        }
    }

    protected function colonySurplus(Planet $colony): int
    {
        // Two producers just feed a full colony. As planet 2 it has to refill for the next settlers.
        return $this->scenario === Scenario::BY_HAND && $this->game->systemLabel($colony) !== 'S0' && $this->hasIronMine($colony) ? 20 : 0;
    }

    // --- A ---

    /**
     * @param list<Ship> $escorts
     *
     * @return iterable<string>
     */
    protected function launch(Ship $ship, Planet $target, array $escorts = []): iterable
    {
        $port = $ship->getPlanet();
        $goal = $this->game->systemLabel($target);
        $step = 'Start nach ' . $goal;
        $escortIds = array_map(static fn (Ship $escort) => $escort->getId(), $escorts);
        $preview = $this->game->service(ColonizePlanetCommandService::class)->preview($ship->getId(), $target->getId(), $escortIds);
        $cause = $preview->cause;
        if ($cause === null) {
            if ($escorts !== []) {
                $this->journal->compareReach($goal, $this->reach($ship, $escorts[0]));
            }
            $way = implode(' > ', array_map($this->game->systemLabel(...), [$port, ...$preview->stops, $target]));
            $result = $this->hop($port, $step, new ColonizePlanetCommand($ship->getId(), $target->getId(), $escortIds));
            if ($result === self::ACTED) {
                $this->journal->flight($way, $preview->ticks, $preview->supplies * (1 + count($escorts)), $goal);
            }
            yield $result;

            return;
        }

        $this->journal->refused($step, $cause);
        if ($cause instanceof InsufficientColonyProvisionsException) {
            // Enlarging the store comes before saving for the provisions, or it could never be paid.
            $stores = [];
            foreach ($preview->provisions as $resource => $amount) {
                $stores[$resource] = $this->storeFor($port, ResourceType::from($resource), $amount + (int) $preview->supplies);
            }
            foreach ($port->isHomePlanet() ? $stores : [] as $resource => $amount) {
                $room = $this->makeRoom($port, ResourceType::from($resource), $amount, $stores);
                if ($room !== null && $room !== self::DONE) {
                    $this->blocked($port, $step, 'Lager zu klein für ' . ResourceType::from($resource)->getLabel(), [], 0);
                    yield $room;
                }
            }
        }
        $this->save($port, $this->provisions($ship, $target));
        $reason = match (true) {
            $cause instanceof InsufficientColonyProvisionsException => $cause->resource->getLabel() . ' für die Siedler',
            $cause instanceof StopoverSuppliesMissingException => sprintf(
                'Zwischenstopp %s ohne %s',
                $this->game->systemLabel($cause->planet),
                implode(', ', array_map(static fn (string $r): string => ResourceType::from($r)->getLabel(), array_keys($cause->missing))),
            ),
            default => $this->missing($port, $cause, []),
        };
        yield $this->blocked($port, $step, $reason, [], 0);
    }

    // --- B ---

    /** @return iterable<string> */
    private function launchEscorted(Ship $ship, Planet $target): iterable
    {
        $port = $ship->getPlanet();
        $transport = $this->transportsAt($port)[0] ?? null;
        if ($transport === null) {
            yield $this->buildShip($port, ShipType::TRANSPORT_SMALL);

            return;
        }
        if (!$transport->isReady($this->game->now())) {
            yield $this->blocked($port, 'Begleitschiff', 'im Bau', [], 0);

            return;
        }
        if ($transport->getCargo()->getResources() === []) {
            $load = array_fill_keys(array_map(static fn (ResourceType $type): string => $type->value, Ship::TANK_RESOURCES), self::ESCORT_CARGO);
            foreach ($load as $resource => $amount) {
                if ($port->getResourceAmount(ResourceType::from($resource)) < $amount) {
                    yield $this->blocked($port, 'Begleitschiff beladen', ResourceType::from($resource)->getLabel(), $load, 0);

                    return;
                }
            }
            yield $this->hop($port, 'Laden', new LoadCargoCommand($transport->getId(), $load));

            return;
        }
        yield from $this->launch($ship, $target, [$transport]);
    }

    /**
     * Which systems the colony ship can reach at this moment, alone and with its escort. Only flight and stopovers
     * count, not the settlers' provisions.
     *
     * @return array<string, array<string, int>> way of travelling => system => ticks
     */
    private function reach(Ship $ship, Ship $transport): array
    {
        $router = $this->game->service(FlightRouter::class);
        $player = $this->game->player();
        $reach = [];
        foreach ($this->game->systems() as $steps => $system) {
            $target = $this->freePlanets($system)[0] ?? null;
            if ($steps === 0 || $target === null) {
                continue;
            }
            foreach (['allein' => [$ship], 'begleitet' => [$ship, $transport]] as $name => $ships) {
                $speed = $ship->getType()->getSpeed();
                $direct = $router->via($ships, $ship->getPlanet(), [], $target, $player, $speed, oneWay: true);
                if ($direct !== null) {
                    $reach[$name . ' direkt']['S' . $steps] = $direct->ticks();
                }
                try {
                    $reach[$name . ' mit Stopps']['S' . $steps] = $router->suppliedRoute($ships, $ship->getPlanet(), $target, $player, $speed)->ticks();
                } catch (DomainException) {
                    // Out of reach.
                }
            }
        }

        return $reach;
    }

    // --- C ---

    /** @return iterable<string> */
    private function flyByHand(Ship $ship, Planet $target): iterable
    {
        $port = $ship->getPlanet();
        if (!$port->isHomePlanet()) {
            foreach ([$ship, ...$this->transportsAt($port)] as $loaded) {
                $fits = fn (int $amount, string $resource): bool
                    => $port->getUnloadableQuantity(ResourceType::from($resource), $amount, $this->game->now()) > 0;
                if ($loaded->getCargo()->getResources() !== []) {
                    // Freight stays on board above its share.
                    $provisions = $this->provisions($ship, $target);
                    foreach (array_intersect_key($provisions, $port->getBulkShares()) as $resource => $amount) {
                        if ($port->getDeliverableQuantity(ResourceType::from($resource), $this->game->now()) < $amount) {
                            yield $this->splitBulk($port, $provisions) ?? self::BLOCKED;

                            return;
                        }
                    }
                    $freight = array_filter($loaded->getCargo()->getResources(), $fits, ARRAY_FILTER_USE_BOTH);
                    if ($freight === []) {
                        continue;
                    }
                    yield $this->hop($port, 'Entladen', new UnloadCargoCommand($loaded->getId(), $freight));

                    return;
                }
            }
            yield from $this->launch($ship, $target);

            return;
        }

        [$stop, $transports, $reason] = $this->planetTwo($ship, $target);
        if ($stop === null) {
            $this->journal->note($this->game->systemLabel($target), 'von Hand nicht möglich: ' . $reason);
            yield from $this->launch($ship, $target);

            return;
        }

        $squad = [$ship];
        foreach (array_slice($this->transportsAt($port), 0, $transports) as $transport) {
            if (!$transport->isReady($this->game->now())) {
                yield $this->blocked($port, 'Transporter', 'im Bau', [], 0);

                return;
            }
            $squad[] = $transport;
        }
        if (count($squad) <= $transports) {
            yield $this->buildShip($port, ShipType::TRANSPORT_SMALL);

            return;
        }
        $load = $this->nextLoad($port, $squad, $this->freightFor($stop, $ship, $target));
        if ($load !== null) {
            yield $load;

            return;
        }

        if ($ship->getFleet() === null) {
            yield $this->hop($port, 'Flotte bilden', new CreateFleetCommand($this->game->playerId, array_map(static fn (Ship $s) => $s->getId(), $squad)));

            return;
        }
        yield $this->move($ship, $stop);
    }

    /** Transports that brought freight fly home for the next trip. Part of the plan of the colonies, see `act()`. */
    protected function sendHome(): string
    {
        foreach ($this->scenario === Scenario::BY_HAND ? $this->game->fleets() : [] as $fleet) {
            $ship = $fleet->getShips()->first();
            $port = $ship === false ? null : $ship->getPlanet();
            if ($port !== null && !$port->isHomePlanet() && $fleet->getColonyShip() === null && !$fleet->isInTransit()) {
                return $this->move($ship, $this->game->home());
            }
        }

        return self::DONE;
    }

    private function move(Ship $ship, Planet $to): string
    {
        $port = $ship->getPlanet();
        $fleet = $ship->getFleet();
        $step = 'Von Hand nach ' . $this->game->systemLabel($to);
        if (isset($this->failed[$port->getId() . $step])) {
            return self::BLOCKED;
        }
        try {
            $route = $this->game->service(MoveFleetCommandService::class)->preview($fleet->getId(), $to->getId());
        } catch (DomainException $e) {
            $this->journal->refused($step, $e);

            return $this->blocked($port, $step, $this->missing($port, $e, []), [], 0);
        }
        $ships = $fleet->getShips()->count();
        $way = implode(' > ', array_map($this->game->systemLabel(...), [$port, ...$route->stops(), $to]));
        $result = $this->hop($port, $step, new MoveFleetCommand($fleet->getId(), $to->getId()));
        if ($result === self::ACTED) {
            $this->journal->flight('von Hand ' . $way, $route->ticks(), $route->supplies() * $ships);
        }

        return $result;
    }

    /**
     * The own planet with the shortest way to the target that can give the settlers their provisions, if need be with
     * freight from home.
     *
     * @return array{?Planet, int, string} planet, transports needed besides the colony ship, why none
     */
    private function planetTwo(Ship $ship, Planet $target): array
    {
        $best = null;
        $reason = 'kein eigener Planet nah genug';
        foreach ($this->game->planets() as $planet) {
            $route = $planet->isHomePlanet() ? null : $this->direct($ship, $planet, $target);
            if ($route === null) {
                continue;
            }
            foreach ($this->provisions($ship, $target) as $resource => $amount) {
                $type = ResourceType::from($resource);
                $tank = in_array($type, Ship::TANK_RESOURCES, true) ? $route->supplies() : 0;
                if ($planet->getStorageCapacityQuantity($type, $this->game->now()) < $this->storeFor($planet, $type, $amount + $tank)) {
                    $reason = sprintf('Lager auf %s zu klein für %s', $this->game->systemLabel($planet), $type->getLabel());
                    continue 2;
                }
            }
            // A full planet grows no third supplier: what is missing there never comes.
            foreach ($planet->getBuildingSlotsUsed() < $planet->getEffectiveBuildingSlotCap($this->game->now()) ? [] : $this->provisions($ship, $target) as $resource => $amount) {
                $type = ResourceType::from($resource);
                if ($type->getStorageKind() !== StorageKind::BULK && $planet->getResourceAmount($type) < $amount) {
                    $reason = sprintf('%s voll bebaut, %s fehlt', $this->game->systemLabel($planet), $type->getLabel());
                    continue 2;
                }
            }
            $volume = 0.0;
            foreach ($this->freightFor($planet, $ship, $target) as $resource => $amount) {
                // An iron mine there delivers the rest while the ship waits.
                $volume += $resource === ResourceType::IRON_ORE->value && $this->hasIronMine($planet)
                    ? 0
                    : $amount * ResourceVolumeConfig::getMultiForResource(ResourceType::from($resource));
            }
            $transports = max(0, (int) ceil(($volume - $ship->getCargoVolumeCapacity()) / 200));
            if ($transports > self::MAX_TRANSPORTS) {
                $reason = sprintf('zu viel Eisenerz nach %s zu bringen', $this->game->systemLabel($planet));
                continue;
            }
            if ($best === null || $route->exactSeconds() < $best[0]) {
                $best = [$route->exactSeconds(), $planet, $transports];
            }
        }

        return $best === null ? [null, 0, $reason] : [$best[1], $best[2], ''];
    }

    private function direct(Ship $ship, Planet $from, Planet $target): ?FlightRoute
    {
        return $this->game->service(FlightRouter::class)
            ->via([$ship], $from, [], $target, $this->game->player(), $ship->getType()->getSpeed(), oneWay: true);
    }

    /** @return array<string, int> ore and coal to load at home, so that enough of it lands on the planet */
    private function freightFor(Planet $planet, Ship $ship, Planet $target): array
    {
        $freight = [];
        foreach ($this->provisions($ship, $target) as $resource => $amount) {
            $type = ResourceType::from($resource);
            $missing = $amount - $planet->getResourceAmount($type);
            if ($type->getStorageKind() === StorageKind::BULK && $missing > 0) {
                $freight[$resource] = $planet->getCargoLanding($this->game->now())->cargoFor($missing);
            }
        }
        asort($freight);

        return $freight;
    }

    /**
     * @param list<Ship>         $squad
     * @param array<string, int> $freight
     *
     * @return ?string NULL: everything on board, or no more room
     */
    private function nextLoad(Planet $port, array $squad, array $freight): ?string
    {
        foreach ($freight as $resource => $amount) {
            $type = ResourceType::from($resource);
            foreach ($squad as $ship) {
                $amount -= $ship->getCargo()->getResources()[$resource] ?? 0;
            }
            foreach ($amount > 0 ? $squad : [] as $ship) {
                $load = min($amount, (int) floor($ship->getCargoVolumeFree() / ResourceVolumeConfig::getMultiForResource($type)));
                if ($load > 0) {
                    return $port->getResourceAmount($type) < $load
                        ? $this->blocked($port, 'Fracht für Planet 2', $type->getLabel(), [$resource => $load], 0)
                        : $this->hop($port, 'Laden', new LoadCargoCommand($ship->getId(), [$resource => $load]));
                }
            }
        }

        return null;
    }

    // --- Helpers ---

    protected function hop(Planet $port, string $step, CommandInterface $command): string
    {
        return $this->dispatch($port, $step, $command, hop: true);
    }

    private function hasIronMine(Planet $planet): bool
    {
        return $this->buildings($planet, BuildingType::IRON_MINE) !== [];
    }

    /** The colony ship that is not on its way to a new colony. */
    private function colonyShip(): ?Ship
    {
        foreach ($this->game->ships() as $ship) {
            if ($ship->getType() === ShipType::COLONY_SHIP && $ship->getFleet()?->getColonyFlight() === null) {
                return $ship;
            }
        }

        return null;
    }

    /** @return list<Ship> */
    private function transportsAt(Planet $planet): array
    {
        return array_values(array_filter(
            $this->game->ships(),
            static fn (Ship $ship): bool => $ship->getType() === ShipType::TRANSPORT_SMALL && $ship->getPlanet() === $planet,
        ));
    }

    /**
     * @param list<Planet|SolarSystem> $except
     *
     * @return list<Planet> the least thirsty first
     */
    protected function freePlanets(SolarSystem $system, array $except = []): array
    {
        $free = array_values(array_filter(
            $system->getPlanets()->toArray(),
            static fn (Planet $planet): bool => $planet->getPlayer() === null && !in_array($planet, $except, true),
        ));
        $need = static fn (Planet $p): float => array_sum(array_map($p->getType()->getConsumptionMultiplier(...), Ship::TANK_RESOURCES));
        usort($free, static fn (Planet $a, Planet $b): int => $need($a) <=> $need($b));

        return $free;
    }

    /** @return array<string, int> what the settlers take along from the planet of departure */
    private function provisions(Ship $ship, Planet $target): array
    {
        $provisions = [];
        foreach ($this->game->service(ColonizePlanetCommandService::class)->preview($ship->getId(), $target->getId())->provisions as $resource => $amount) {
            $provisions[$resource] = max(0, $amount - $ship->getColonySupply(ResourceType::from($resource)));
        }

        return $provisions;
    }

    /** Production stops at the limit, then people drink: after a tick a store is never quite full. */
    private function storeFor(Planet $planet, ResourceType $type, int $amount): int
    {
        return $amount + (new PopulationConsumptionConfig())->getDemandPerTick($type, $planet->getType(), $planet->getPopulation()->getCap());
    }
}
