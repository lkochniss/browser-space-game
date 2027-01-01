<?php

declare(strict_types=1);

namespace App\Trade\Service;

use App\Common\Interface\ClockInterface;
use App\Common\ValueObject\Rounding;
use App\Fleet\Model\Fleet;
use App\Fleet\Service\FlightRouter;
use App\Fleet\ValueObject\FleetId;
use App\Fleet\ValueObject\FleetStatus;
use App\Planet\Exception\PlanetNotFoundException;
use App\Planet\Model\Planet;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Player\Exception\PlayerNotFoundException;
use App\Player\Model\Player;
use App\Player\Repository\PlayerRepository;
use App\Player\ValueObject\PlayerId;
use App\Resource\Service\ResourceVolumeConfig;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Exception\ShipUnderRepairException;
use App\Ship\Exception\InsufficientShipSuppliesException;
use App\Ship\Exception\ShipNotFoundException;
use App\Ship\Exception\ShipNotReadyException;
use App\Ship\Model\Ship;
use App\Ship\Repository\ShipRepository;
use App\Ship\ValueObject\ShipId;
use App\Trade\Exception\InvalidTradeRouteException;
use App\Trade\Exception\ShipAlreadyBoundException;
use App\Trade\Model\TradeRoute;
use App\Trade\Repository\TradeRouteRepository;
use App\Trade\ValueObject\RouteGood;
use App\Trade\ValueObject\TradeRouteId;
use App\Trade\ValueObject\TradeRouteRefusal;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-110 Foundation-Service für CreateFixedRoute + CreateSingleTrip Commands.
 * Beide teilen sich Validation + Fleet-Auto-Setup.
 *
 * Fleet-Setup: Route bindet das Schiff an eine dedizierte single-ship Fleet
 * (analog T-017 CreateFleetCommand, aber ohne dessen Validation-Stack).
 * Cancel-Route unbindet das Ship wieder.
 */
readonly class CreateTradeRouteCommandService
{
    public const MAX_GOODS = 3;

    /** Größer als jedes Lager, klein genug zum Rechnen. */
    public const MAX_AMOUNT = 1_000_000_000;

    public function __construct(
        private EntityManagerInterface $em,
        private PlayerRepository $playerRepo,
        private PlanetRepository $planetRepo,
        private ShipRepository $shipRepo,
        private TradeRouteRepository $routeRepo,
        private FlightRouter $router,
        private TradeRouteLoadPlanner $planner,
        private RoundTripPlanner $roundTrips,
        private ClockInterface $clock,
    ) {
    }

    /**
     * T-341. Zeit und IDs gibt nur der Welt-Tick vor (T-348): dort steht die Uhr schon am Ende des Sprungs, und zufällige IDs
     * änderten die Reihenfolge der Routen.
     *
     * @param list<RouteGood> $outbound
     * @param list<RouteGood> $return
     */
    public function createFixed(
        PlayerId $playerId,
        ShipId $shipId,
        PlanetId $sourceId,
        PlanetId $targetId,
        array $outbound,
        array $return,
        ?DateTimeImmutable $now = null,
        ?TradeRouteId $routeId = null,
        ?FleetId $fleetId = null,
    ): TradeRoute {
        [$player, $source, $target, $ship] = $this->resolveAndValidate($playerId, $shipId, $sourceId, $targetId, $now);
        $this->assertGoods($outbound, $return);
        if ($ship->getCargoVolumeCapacity() <= 0) {
            throw new InvalidTradeRouteException(TradeRouteRefusal::CARGO_TOO_SMALL);
        }
        // T-358: Auch der Vorrat für den Rückflug muss neben der Ware mitkommen. Fehlt er nur im Lager, wartet die Route am Start.
        $this->roundTrips->plan([$ship], $source, $target, $player, $outbound, $now ?? $this->clock->now());

        $route = TradeRoute::createFixed(
            id: $routeId ?? TradeRouteId::generate(),
            owner: $player,
            source: $source,
            target: $target,
            ship: $ship,
            outbound: $this->withReserves($outbound, $source, $now),
            return: $this->withReserves($return, $target, $now),
        );

        return $this->save($route, $fleetId);
    }

    /**
     * T-349: Für die Aufgabe eines Gouverneurs. Zeit und IDs wie bei `createFixed()`.
     *
     * @param TradeRoute|null $previous eine frühere Route für dieselbe Aufgabe: was sie heute gebracht hat, zählt mit
     */
    public function createDaily(
        PlayerId $playerId,
        ShipId $shipId,
        PlanetId $sourceId,
        PlanetId $targetId,
        RouteGood $good,
        ?TradeRoute $previous,
        DateTimeImmutable $now,
        TradeRouteId $routeId,
        FleetId $fleetId,
    ): TradeRoute {
        [$player, $source, $target, $ship] = $this->resolveAndValidate($playerId, $shipId, $sourceId, $targetId, $now);
        $this->assertGoods([$good], []);
        if ($ship->getCargoVolumeCapacity() <= 0) {
            throw new InvalidTradeRouteException(TradeRouteRefusal::CARGO_TOO_SMALL);
        }
        $this->roundTrips->plan([$ship], $source, $target, $player, [$good], $now);

        $route = TradeRoute::createDaily($routeId, $player, $source, $target, $ship, $this->withReserves([$good], $source, $now)[0]);
        if ($previous !== null) {
            $route->continueCountOf($previous);
        }

        return $this->save($route, $fleetId);
    }

    public function createSingleTrip(
        PlayerId $playerId,
        ShipId $shipId,
        PlanetId $sourceId,
        PlanetId $targetId,
        ResourceType $resource,
        int $qty,
    ): TradeRoute {
        [$player, $source, $target, $ship] = $this->resolveAndValidate($playerId, $shipId, $sourceId, $targetId);
        $this->assertGoods([new RouteGood($resource, $qty)], []);
        // Eine Einzelfahrt liefert die ganze Menge auf einmal.
        $neededVolume = (int) Rounding::ceil($qty * ResourceVolumeConfig::getMultiForResource($resource));
        if ($ship->getCargoVolumeCapacity() < $neededVolume) {
            throw new InvalidTradeRouteException(TradeRouteRefusal::CARGO_TOO_SMALL);
        }
        $this->assertReachable($player, $source, $target, $ship);

        $route = TradeRoute::createSingleTrip(
            id: TradeRouteId::generate(),
            owner: $player,
            source: $source,
            target: $target,
            ship: $ship,
            resource: $resource,
            qty: $qty,
        );

        return $this->save($route);
    }

    /**
     * @return array{Player, Planet, Planet, Ship}
     */
    private function resolveAndValidate(PlayerId $playerId, ShipId $shipId, PlanetId $sourceId, PlanetId $targetId, ?DateTimeImmutable $now = null): array
    {
        $player = $this->playerRepo->find($playerId) ?? throw new PlayerNotFoundException($playerId);
        $source = $this->planetRepo->find($sourceId) ?? throw new PlanetNotFoundException($sourceId);
        $target = $this->planetRepo->find($targetId) ?? throw new PlanetNotFoundException($targetId);

        if ($sourceId->equals($targetId)) {
            throw new InvalidTradeRouteException(TradeRouteRefusal::SAME_PLANET);
        }
        if (!$source->isOwnedBy($player) || !$target->isOwnedBy($player)) {
            throw new InvalidTradeRouteException(TradeRouteRefusal::PLANET_NOT_OWNED);
        }

        $ship = $this->shipRepo->find($shipId);
        if ($ship === null || ($ship->getOwner() ?? $player) !== $player) {
            throw new ShipNotFoundException($shipId);
        }
        if (!$ship->isTransport()) {
            throw new InvalidTradeRouteException(TradeRouteRefusal::NOT_A_TRANSPORT);
        }
        if (!$ship->isReady($now ?? $this->clock->now())) {
            throw new ShipNotReadyException($shipId);
        }
        if ($ship->isUnderRepair($now ?? $this->clock->now())) {
            throw new ShipUnderRepairException($shipId);
        }
        if ($ship->getFleet() !== null || $this->routeRepo->findByShip($ship) !== null) {
            throw new ShipAlreadyBoundException($shipId);
        }
        if ($ship->getPlanet() !== $source) {
            throw new InvalidTradeRouteException(TradeRouteRefusal::SHIP_NOT_DOCKED);
        }

        return [$player, $source, $target, $ship];
    }

    /**
     * @param list<RouteGood> $outbound
     * @param list<RouteGood> $return
     */
    private function assertGoods(array $outbound, array $return): void
    {
        if ($outbound === []) {
            throw new InvalidTradeRouteException(TradeRouteRefusal::NO_GOODS);
        }
        $outboundTypes = [];
        foreach ([$outbound, $return] as $goods) {
            if (count($goods) > self::MAX_GOODS) {
                throw new InvalidTradeRouteException(TradeRouteRefusal::TOO_MANY_GOODS);
            }
            $types = [];
            foreach ($goods as $good) {
                $type = $good->resource;
                if (in_array($type, $types, true)) {
                    throw new InvalidTradeRouteException(TradeRouteRefusal::DUPLICATE_GOOD, $type);
                }
                // Hin und her gefahren kostet sie nur Vorrat.
                if (in_array($type, $outboundTypes, true)) {
                    throw new InvalidTradeRouteException(TradeRouteRefusal::SAME_GOOD_BOTH_WAYS, $type);
                }
                if ($good->target < 1 || $good->target > self::MAX_AMOUNT) {
                    throw new InvalidTradeRouteException(TradeRouteRefusal::INVALID_TARGET, $type);
                }
                if ($good->reserve !== null && ($good->reserve < 0 || $good->reserve > self::MAX_AMOUNT)) {
                    throw new InvalidTradeRouteException(TradeRouteRefusal::INVALID_RESERVE, $type);
                }
                $types[] = $type;
            }
            $outboundTypes = $types;
        }
    }

    /**
     * Ohne Angabe bleiben Wasser, Nahrung und (ohne Atemluft) Sauerstoff für `TradeRouteLoadPlanner::SUPPLY_TICKS` Ticks am Startplaneten, höchstens die halbe
     * Lagergrenze dort (T-359), sonst nichts.
     *
     * @param list<RouteGood> $goods
     *
     * @return list<RouteGood>
     */
    private function withReserves(array $goods, Planet $from, ?DateTimeImmutable $now): array
    {
        $now ??= $this->clock->now();

        return array_map(
            fn (RouteGood $good): RouteGood => $good->withReserve($good->reserve ?? $this->planner->defaultReserve($from, $good->resource, $now)),
            $goods,
        );
    }

    private function save(TradeRoute $route, ?FleetId $fleetId = null): TradeRoute
    {
        $this->bindShipToRouteFleet($route->getBoundShip(), $route->getSourcePlanet(), $route->getOwner(), $fleetId);
        $this->em->persist($route);
        $this->em->flush();

        return $route;
    }

    /**
     * T-290: Wirft dieselben Ablehnungen wie ein Flug von Hand. Fehlender Vorrat ist keine: dann wartet die Route am Start.
     *
     * @throws \App\Fleet\Exception\InterSystemTravelLockedException
     * @throws \App\Fleet\Exception\JumpRangeExceededException
     * @throws \App\Ship\Exception\FlightOutOfRangeException
     * @throws \App\Fleet\Exception\StopoverSuppliesMissingException T-379: nur über einen Stopp, der den nötigen Vorrat weder hat noch herstellt
     */
    private function assertReachable(Player $player, Planet $source, Planet $target, Ship $ship): void
    {
        try {
            $this->router->tradeRoute([$ship], $source, $target, $player, $ship->getType()->getSpeed(), $this->clock->now());
        } catch (InsufficientShipSuppliesException) {
        }
    }

    private function bindShipToRouteFleet(Ship $ship, Planet $source, Player $player, ?FleetId $fleetId): void
    {
        $fleet = new Fleet(
            id: $fleetId ?? FleetId::generate(),
            player: $player,
            status: FleetStatus::DOCKED,
            originPlanet: $source,
        );
        $fleet->attachShip($ship);
        $this->em->persist($fleet);
    }
}
