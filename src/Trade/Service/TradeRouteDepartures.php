<?php

declare(strict_types=1);

namespace App\Trade\Service;

use App\Fleet\Exception\StopoverSuppliesMissingException;
use App\Fleet\Model\Fleet;
use App\Fleet\Service\DriveService;
use App\Fleet\Service\FleetRouteService;
use App\Fleet\Service\FlightPlanner;
use App\Fleet\Service\MoveFleetCommandService;
use App\Fleet\Service\StopoverSupplyService;
use App\Fleet\ValueObject\PreparedFlight;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\Research\Repository\PlayerResearchRepository;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Exception\InsufficientShipSuppliesException;
use App\Ship\Model\Ship;
use App\SolarSystem\Repository\SolarSystemRepository;
use App\Trade\Model\TradeRoute;
use App\Trade\ValueObject\RouteDeparture;
use App\Trade\ValueObject\RouteGood;
use App\Trade\ValueObject\RouteSupplies;
use Symfony\Contracts\Service\ResetInterface;
use WeakMap;

/**
 * T-341: Plant die Flüge der Handelsrouten. Die Routensuche ist teuer: eine Route, der Vorrat fehlt oder deren Fracht sich mit dem
 * Tankbedarf noch nicht lohnt, soll sie nicht in jedem Tick wiederholen.
 *
 * Gemerkt wird nur, was sich ohne neue Suche sicher sagen lässt: solange Forschung, eigene Planeten, Tank und Fracht gleich sind,
 * braucht ein Flug ohne Zwischenstopp denselben Vorrat. Bei Zwischenstopps entscheiden bei Gleichstand Bestände über den Weg, darum
 * wird dort immer neu geplant. T-379: Ebenso, wenn der Vorrat von Stopps den Weg bestimmt (`FlightRoute::$dependsOnStops`), auch wenn er
 * direkt führt.
 */
class TradeRouteDepartures implements ResetInterface
{
    /** @var array<string, array{state: string, stock: array<string, int>, supplies: RouteSupplies}> Flug => was er vom Planeten braucht */
    private array $known = [];

    /**
     * T-379: Flüge, denen nur der Vorrat an Stopps fehlt, mit dem Stand, bei dem das galt. Ohne ihn suchte eine wartende Route in jedem
     * Tick jeden Umweg neu ab.
     *
     * @var array<string, string>
     */
    private array $dry = [];

    /** @var WeakMap<Player, string> Forschung, eigene Planeten und Zahl der Systeme, einmal je Tick: danach sind es neue Objekte */
    private WeakMap $players;

    public function __construct(
        private readonly MoveFleetCommandService $moveFleet,
        private readonly PlayerResearchRepository $research,
        private readonly RoundTripPlanner $roundTrips,
        private readonly FleetRouteService $fleetRoutes,
        private readonly FlightPlanner $planner,
        private readonly StopoverSupplyService $stopoverSupplies,
        private readonly DriveService $drives,
        private readonly SolarSystemRepository $systems,
    ) {
        $this->players = new WeakMap();
    }

    /** Vor jedem Tick: Forschung und Planeten können sich geändert haben. */
    public function startTick(): void
    {
        $this->players = new WeakMap();
    }

    public function reset(): void
    {
        $this->known = [];
        $this->dry = [];
        $this->startTick();
    }

    /**
     * @return PreparedFlight|null NULL, solange Tank und Bestand den Flug nicht decken oder ein Stopp nichts zum Tanken hat (T-379): dann wartet die Route
     *
     * @throws \DomainException wenn der Flug gar nicht geht
     */
    public function prepare(TradeRoute $route, Fleet $fleet, Planet $target, \DateTimeImmutable $now, RouteDeparture $departure): ?PreparedFlight
    {
        $key = self::key($fleet, $target, $departure);
        if (isset($this->dry[$key]) && $this->dry[$key] === $this->stateWithStops($route, $fleet, $target, $now)) {
            return null;
        }
        $known = $this->recall($fleet, $target, $departure);
        foreach ($known['stock'] ?? [] as $value => $needed) {
            if ($this->stockAt($fleet, $value) < $needed) {
                return null;
            }
        }
        try {
            $flight = $this->plan($route, $fleet, $target, $now, $departure);
        } catch (StopoverSuppliesMissingException) {
            if (!self::isSalvaging($fleet)) {
                $this->dry[$key] = $this->stateWithStops($route, $fleet, $target, $now);
            }

            return null;
        } catch (InsufficientShipSuppliesException) {
            return null;
        }
        $known = ['state' => $this->stateOf($fleet), 'stock' => [], 'supplies' => $this->suppliesFor($flight)];
        $isReady = true;
        try {
            $this->assertReady($flight);
        } catch (InsufficientShipSuppliesException $e) {
            $isReady = false;
            foreach ($e->missing as $value => $missing) {
                // T-358: Ohne Tanken hilft kein Bestand, nur Vorrat an Bord. Der steckt in `state`.
                $known['stock'][$value] = $flight->refuel ? $this->stockAt($fleet, $value) + $missing : PHP_INT_MAX;
            }
        }
        // Eine laufende Bergung ändert Fracht und Laderaum mit der Zeit.
        if ($flight->route->stops() === [] && !$flight->route->dependsOnStops && !self::isSalvaging($fleet)) {
            $this->known[$key] = $known;
        }
        if (!$isReady) {
            return null;
        }

        return $flight;
    }

    /**
     * Dieselbe Prüfung wie `prepare()` für die Anzeige: nennt den fehlenden Vorrat und merkt sich nichts.
     *
     * @throws InsufficientShipSuppliesException solange Tank und Bestand den Flug nicht decken
     * @throws StopoverSuppliesMissingException  T-379: solange ein Stopp den nötigen Vorrat weder hat noch herstellt
     * @throws \DomainException                  wenn der Flug gar nicht geht
     */
    public function check(TradeRoute $route, Fleet $fleet, Planet $target, \DateTimeImmutable $now, RouteDeparture $departure): PreparedFlight
    {
        $flight = $this->plan($route, $fleet, $target, $now, $departure);
        $this->assertReady($flight);

        return $flight;
    }

    /** @throws InsufficientShipSuppliesException */
    private function assertReady(PreparedFlight $flight): void
    {
        $this->moveFleet->assertReady($flight);
        $this->roundTrips->assertStopsCovered($flight);
    }

    /** @throws \DomainException */
    private function plan(TradeRoute $route, Fleet $fleet, Planet $target, \DateTimeImmutable $now, RouteDeparture $departure): PreparedFlight
    {
        if ($departure !== RouteDeparture::ROUND_TRIP) {
            return $this->moveFleet->planFlight($fleet->getId(), $target->getId(), $now, $departure !== RouteDeparture::WAY_BACK);
        }
        $ships = $this->fleetRoutes->settledShips($fleet, $now);
        $trip = $this->roundTrips->plan($ships, $route->getSourcePlanet(), $target, $fleet->getPlayer(), $route->getOutboundGoods(), $now);

        return new PreparedFlight($fleet, $trip->route, $ships, $now, $trip->returnSupplies, $trip->supplyCargo);
    }

    /**
     * Was Tank und Laderaum als Vorrat brauchen. Er geht vor: sonst nähme die Ware dem Schiff den Vorrat für den Flug. T-358: Vom Ziel
     * aus kommt nichts dazu, dort bleibt an Bord, was der Tank für den Rückflug nicht deckt.
     */
    public function suppliesFor(PreparedFlight $flight): RouteSupplies
    {
        $fromPlanet = $aboard = [];
        $needed = $flight->route->first()->flight->supplies() + $flight->route->laterCargo;
        foreach (Ship::TANK_RESOURCES as $type) {
            $tank = $cargo = 0;
            foreach ($flight->ships as $ship) {
                $tank += $ship->getSupply($type);
                $cargo += $ship->getCargo()->getResource($type);
            }
            $aboard[$type->value] = $flight->refuel ? $flight->supplyCargo : max(0, $needed - $tank);
            $fromPlanet[$type->value] = $this->moveFleet->tankDemand($flight, $type) + ($flight->refuel ? max(0, $flight->supplyCargo - $cargo) : 0);
        }

        return new RouteSupplies($fromPlanet, array_filter($aboard));
    }

    /** Vorrat des letzten gleichen Flugplans, leer ohne einen. */
    public function lastSupplies(Fleet $fleet, Planet $target, RouteDeparture $departure): RouteSupplies
    {
        return $this->recall($fleet, $target, $departure)['supplies'] ?? new RouteSupplies();
    }

    public function launch(PreparedFlight $flight): void
    {
        foreach (RouteDeparture::cases() as $departure) {
            $key = self::key($flight->fleet, $flight->route->destination(), $departure);
            unset($this->known[$key], $this->dry[$key]);
        }
        $this->moveFleet->launch($flight);
    }

    /** @return array{state: string, stock: array<string, int>, supplies: RouteSupplies}|null */
    private function recall(Fleet $fleet, Planet $target, RouteDeparture $departure): ?array
    {
        $known = $this->known[self::key($fleet, $target, $departure)] ?? null;

        return $known !== null && $known['state'] === $this->stateOf($fleet) ? $known : null;
    }

    private function stockAt(Fleet $fleet, string $resource): int
    {
        return $fleet->getOriginPlanet()?->getResourceAmount(ResourceType::from($resource)) ?? 0;
    }

    private static function key(Fleet $fleet, object $target, RouteDeparture $departure): string
    {
        return $fleet->getId() . '>' . $target->getId() . ':' . $departure->value;
    }

    /** Alles außer dem Bestand, wovon Weg und Tankbedarf abhängen. */
    private function stateOf(Fleet $fleet): string
    {
        $ships = [];
        foreach ($fleet->getShips() as $ship) {
            $ships[] = [(string) $ship->getId(), $ship->getCargo()->getResources(), ...array_map($ship->getSupply(...), Ship::TANK_RESOURCES)];
        }

        return json_encode([(string) $fleet->getOrigin()?->getId(), $ships, $this->players[$fleet->getPlayer()] ??= $this->stateOfPlayer($fleet->getPlayer())], JSON_THROW_ON_ERROR);
    }

    /**
     * T-379: Dazu, was die möglichen Stopps hergeben. Mehr als ein voller Tank zählt nicht, sonst änderte sich der Stand in jedem Tick.
     *
     * Hier muss alles stehen, was `RoundTripPlanner::plan()` und `FlightRouter::tradeRoute()` lesen. Fehlt etwas, steht die Route still,
     * ohne dass `check()` einen Grund nennt.
     */
    private function stateWithStops(TradeRoute $route, Fleet $fleet, Planet $target, \DateTimeImmutable $now): string
    {
        $drives = $this->drives->drivesOf($fleet->getPlayer());
        $tanks = array_sum($fleet->getShips()->map(static fn (Ship $ship): int => $drives->tankTicks($ship->getType()))->toArray());
        $stops = [];
        foreach ($this->planner->ownPlanets($fleet->getPlayer()) as $planet) {
            if ($planet !== $target && $planet !== $fleet->getOrigin()) {
                $stops[(string) $planet->getId()] = array_map(static fn (int $amount): int => min($amount, $tanks), $this->stopoverSupplies->available($planet, $now));
            }
        }
        ksort($stops);

        // Tanks, Tempo, Laderaum, Ware und der Raumhafen am Ziel (kleinste Lieferung) bestimmen, wie viel Vorrat nötig ist und wie viel mitkommt.
        $holds = $fleet->getShips()->map(static fn (Ship $ship): int => $ship->getCargoVolumeCapacity())->getValues();
        $goods = array_map(static fn (RouteGood $good): string => $good->resource->value, $route->getOutboundGoods());

        return $this->stateOf($fleet) . json_encode([$tanks, $drives->flightTimePercent, $holds, $goods, $target->getCargoLanding($now)->hasSpaceport, $stops], JSON_THROW_ON_ERROR);
    }

    private static function isSalvaging(Fleet $fleet): bool
    {
        return $fleet->getShips()->exists(static fn (int|string $key, Ship $ship): bool => $ship->isSalvaging());
    }

    /** Neue Systeme bringen neue Sprungwege und Wurmlöcher. */
    private function stateOfPlayer(Player $player): string
    {
        $state = ['systems' . $this->systems->count([])];
        foreach ($this->research->findByPlayer($player) as $research) {
            $state[] = $research->getNodeSlug() . $research->getLevel();
        }
        foreach ($player->getPlanets() as $planet) {
            if ($planet->isOwnedBy($player)) {
                $state[] = (string) $planet->getId();
            }
        }
        sort($state);

        return implode(',', $state);
    }
}
