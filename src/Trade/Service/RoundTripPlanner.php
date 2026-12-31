<?php

declare(strict_types=1);

namespace App\Trade\Service;

use App\Fleet\Exception\InterSystemTravelLockedException;
use App\Fleet\Exception\JumpRangeExceededException;
use App\Fleet\Service\DriveService;
use App\Fleet\Service\FlightPlanner;
use App\Fleet\Service\FlightRouter;
use App\Fleet\ValueObject\Drives;
use App\Fleet\ValueObject\FlightRoute;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\Resource\Service\ResourceVolumeConfig;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Exception\FlightOutOfRangeException;
use App\Ship\Exception\InsufficientShipSuppliesException;
use App\Ship\Model\Ship;
use App\Ship\Service\ShipTankService;
use App\Trade\ValueObject\RouteGood;
use App\Trade\ValueObject\RoundTrip;
use App\Trade\ValueObject\RouteSupplies;
use DateTimeImmutable;

/**
 * T-358: Plant Hin- und Rückflug einer Handelsroute, nur lesend. Am Ziel wird nichts getankt, darum muss die letzte Etappe zum Ziel samt
 * der ersten Etappe zurück in Tank und Laderaum passen. An Zwischenstopps wird wie bei jedem Flug getankt.
 *
 * Gerechnet wird ohne Fracht an Bord: die Ware soll nicht für den Flug verbraucht werden. Ob der Bestand reicht, prüft der Aufrufer.
 */
readonly class RoundTripPlanner
{
    public function __construct(
        private FlightRouter $router,
        private FlightPlanner $planner,
        private DriveService $drives,
        private ShipTankService $tanks,
        private StockLedger $stock,
    ) {
    }

    /**
     * @param list<Ship>      $ships    der Transporter der Route, er liegt an der Quelle
     * @param list<RouteGood> $outbound
     *
     * @throws InterSystemTravelLockedException
     * @throws JumpRangeExceededException
     * @throws FlightOutOfRangeException auch, wenn neben dem Vorrat für den Rückflug kein Platz für Ware bleibt
     */
    public function plan(array $ships, Planet $source, Planet $target, Player $owner, array $outbound, DateTimeImmutable $now): RoundTrip
    {
        $drives = $this->drives->drivesOf($owner);
        $ships = array_map($this->withoutCargo(...), $ships);
        $speed = min(array_map(static fn (Ship $ship): float => $ship->getType()->getSpeed(), $ships));
        $out = $this->router->route($ships, $source, $target, $owner, $speed);
        $full = array_map(fn (Ship $ship): Ship => $this->withTank($ship, $drives->tankTicks($ship->getType())), $ships);
        $back = $this->router->route($full, $target, $source, $owner, $speed, refuel: false)->first()->flight->supplies();

        $room = self::roomForSupplies($ships, $target, $outbound, $now);
        $trip = $this->trip($out, $ships, $drives, $back);
        if ($trip->supplyCargo > $room) {
            $last = $out->legs[count($out->legs) - 1]->flight->supplies();

            return $this->detour($ships, $source, $target, $owner, $speed, $drives, $room) ?? throw new FlightOutOfRangeException(
                $ships[0]->getType(),
                $last + $back,
                $drives->tankTicks($ships[0]->getType()),
                $back,
                ownTarget: true,
                holdSupplies: $trip->supplyCargo,
                holdRoom: $room,
            );
        }

        return $trip;
    }

    /** @param list<Ship> $ships ohne Fracht */
    private function trip(FlightRoute $out, array $ships, Drives $drives, int $back): RoundTrip
    {
        $later = $this->tanks->laterCargo($out->legs, $ships, $drives, $back);
        $first = $out->first()->flight->supplies() + (count($out->legs) === 1 ? $back : 0);

        return new RoundTrip($out->withReturnSupplies($back, $later), $back, $later + $this->tanks->cargoNeed($ships, $drives, $first));
    }

    /**
     * Der schnellste Weg braucht zu viel Laderaum: ein langsamerer über eigene Planeten näher am Ziel. NULL ohne einen.
     *
     * @param list<Ship> $ships ohne Fracht
     * @param int        $room  Vorrat je Rohstoff, der neben der Ware höchstens in den Laderaum passt
     */
    private function detour(array $ships, Planet $source, Planet $target, Player $owner, float $speed, Drives $drives, int $room): ?RoundTrip
    {
        $first = [];
        foreach ($this->planner->ownPlanets($owner) as $planet) {
            if ($planet !== $target) {
                $first[] = $this->planner->flight($target, $planet, $owner, $speed)->supplies();
            }
        }
        sort($first);
        $loaded = $ships;
        $loaded[0] = $ships[0]->detachedCopy();
        foreach ($room > 0 ? Ship::TANK_RESOURCES : [] as $type) {
            $this->stock->grantCargo($loaded[0], $type, $room);
        }
        foreach (array_unique($first) as $back) {
            try {
                $out = $this->router->route($loaded, $source, $target, $owner, $speed, reserve: $back);
                $arrived = array_map(fn (Ship $ship): Ship => $this->withTank($ship, $back), $ships);
                $this->router->route($arrived, $target, $source, $owner, $speed, refuel: false);
            } catch (FlightOutOfRangeException|JumpRangeExceededException|InsufficientShipSuppliesException) {
                continue;
            }
            $trip = $this->trip($out, $ships, $drives, $back);
            if ($trip->supplyCargo <= $room) {
                return $trip;
            }
        }

        return null;
    }

    /**
     * Vorrat je Rohstoff, der höchstens in den Laderaum darf, damit noch die kleinste lieferbare Menge einer Ware mitkommt.
     *
     * @param list<Ship>      $ships
     * @param list<RouteGood> $outbound
     */
    private static function roomForSupplies(array $ships, Planet $target, array $outbound, DateTimeImmutable $now): int
    {
        $hold = array_sum(array_map(static fn (Ship $ship): int => $ship->getCargoVolumeCapacity(), $ships));
        // Ohne Raumhafen landen nur ganze Lose.
        $lot = $target->getCargoLanding($now)->smallestLot();
        $least = min(array_map(static fn (RouteGood $good): float => $lot * ResourceVolumeConfig::getMultiForResource($good->resource), $outbound));
        $amount = 0;
        while (RouteSupplies::volumeOf(array_fill_keys(array_map(static fn (ResourceType $type): string => $type->value, Ship::TANK_RESOURCES), $amount + 1)) <= $hold - $least) {
            ++$amount;
        }

        return $amount;
    }

    private function withTank(Ship $ship, int $level): Ship
    {
        $copy = $ship->detachedCopy();
        $this->stock->drainTank($copy, PHP_INT_MAX);
        $this->stock->grantTank($copy, $level);

        return $copy;
    }

    private function withoutCargo(Ship $ship): Ship
    {
        $copy = $ship->detachedCopy();
        foreach ($copy->getCargo()->getResources() as $resource => $amount) {
            $this->stock->jettison($copy, ResourceType::from($resource), $amount);
        }

        return $copy;
    }
}
