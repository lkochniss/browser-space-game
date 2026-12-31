<?php

declare(strict_types=1);

namespace App\Trade\Service;

use App\Fleet\Exception\InterSystemTravelLockedException;
use App\Fleet\Exception\JumpRangeExceededException;
use App\Fleet\Exception\StopoverSuppliesMissingException;
use App\Fleet\Service\DriveService;
use App\Fleet\Service\FlightPlanner;
use App\Fleet\Service\FlightRouter;
use App\Fleet\ValueObject\Drives;
use App\Fleet\ValueObject\FlightRoute;
use App\Fleet\ValueObject\PreparedFlight;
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
 * T-379: Ein Zwischenstopp, hin oder zurück, muss haben oder herstellen, was dem Schiff dort fehlt. Sonst gilt ein anderer Weg.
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
     * @throws StopoverSuppliesMissingException T-379: nur über einen Stopp, der den nötigen Vorrat weder hat noch herstellt
     */
    public function plan(array $ships, Planet $source, Planet $target, Player $owner, array $outbound, DateTimeImmutable $now): RoundTrip
    {
        $drives = $this->drives->drivesOf($owner);
        $ships = array_map($this->withoutCargo(...), $ships);
        $speed = min(array_map(static fn (Ship $ship): float => $ship->getType()->getSpeed(), $ships));
        $out = $this->router->route($ships, $source, $target, $owner, $speed);
        $full = array_map(fn (Ship $ship): Ship => $this->withTank($ship, $drives->tankTicks($ship->getType())), $ships);
        $home = $this->router->route($full, $target, $source, $owner, $speed, refuel: false);
        $back = $home->first()->flight->supplies();

        $room = self::roomForSupplies($ships, $target, $outbound, $now);
        $trip = $this->trip($out, $ships, $drives, $back);
        $fits = $trip->supplyCargo <= $room;
        $shortage = $fits ? $this->shortageOn($trip, $home, $ships, $source, $target, $owner, $now) : null;
        if (!$fits || $shortage !== null) {
            $last = $out->legs[count($out->legs) - 1]->flight->supplies();

            return $this->detour($ships, $source, $target, $owner, $speed, $drives, $room, $now, $fits ? $back : null, $shortage) ?? throw $shortage ?? new FlightOutOfRangeException(
                $ships[0]->getType(),
                $last + $back,
                $drives->tankTicks($ships[0]->getType()),
                $back,
                ownTarget: true,
                holdSupplies: $trip->supplyCargo,
                holdRoom: $room,
            );
        }

        // Ohne Stopp hin und zurück ändert ihr Vorrat nichts am Weg.
        return $out->stops() === [] && $home->stops() === [] ? $trip : self::dependingOnStops($trip);
    }

    /**
     * T-379: Der erste Stopp hin oder zurück, dem etwas zum Nachtanken fehlt.
     *
     * @param FlightRoute $home  Rückflug
     * @param list<Ship>  $ships ohne Fracht
     */
    private function shortageOn(RoundTrip $trip, FlightRoute $home, array $ships, Planet $source, Planet $target, Player $owner, DateTimeImmutable $now): ?StopoverSuppliesMissingException
    {
        return $this->router->tradeShortage($this->loaded($ships, $trip->supplyCargo), $source, $trip->route, $owner, $now, fullTanks: true)
            ?? $this->router->tradeShortage(
                array_map(fn (Ship $ship): Ship => $this->withTank($ship, $trip->returnSupplies), $ships),
                $target,
                $home,
                $owner,
                $now,
                refuel: false,
            );
    }

    /**
     * T-379: Ob der Abflugort genug hat, damit das Schiff an den Stopps nur braucht, was es dort gibt. Die Planung rechnet mit vollen
     * Tanks ab dem Start, die erste Etappe allein käme auch mit weniger weg.
     *
     * @throws InsufficientShipSuppliesException nennt, was am Abflugort fehlt
     */
    public function assertStopsCovered(PreparedFlight $flight): void
    {
        $route = $flight->route;
        if ($route->stops() === [] || !$flight->refuel) {
            return;
        }
        $owner = $flight->fleet->getPlayer();
        $origin = $flight->fleet->getOrigin();
        $stock = $this->tanks->stockOf($origin, $owner);
        $ships = $flight->ships;
        $isRoundTrip = $flight->returnSupplies > 0;
        if ($isRoundTrip) {
            // Der Vorrat für den Laderaum kommt auch von hier.
            foreach ($stock as $value => $amount) {
                $aboard = array_sum(array_map(static fn (Ship $ship): int => $ship->getCargo()->getResource(ResourceType::from($value)), $ships));
                $stock[$value] = max(0, $amount - max(0, $flight->supplyCargo - $aboard));
            }
            $ships = $this->loaded(array_map($this->withoutCargo(...), $ships), $flight->supplyCargo);
        }
        $shortage = $this->router->tradeShortage($ships, $origin, $route, $owner, $flight->at, fullTanks: $isRoundTrip, originStock: $stock);
        if ($shortage !== null) {
            throw new InsufficientShipSuppliesException($shortage->missing, $route->supplies() + $route->reserve, true, $route->reserve, ownTarget: true);
        }
    }

    private static function dependingOnStops(RoundTrip $trip): RoundTrip
    {
        return new RoundTrip($trip->route->dependingOnStops(), $trip->returnSupplies, $trip->supplyCargo);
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
     * T-379: Ebenso, wenn auf ihm einem Stopp Vorrat fehlt. Stopps, die ihn nicht liefern, nimmt auch der Umweg nicht.
     *
     * @param list<Ship> $ships ohne Fracht
     * @param int        $room  Vorrat je Rohstoff, der neben der Ware höchstens in den Laderaum passt
     * @param int|null   $back  Rückflugvorrat, der zuerst versucht wird
     * @param StopoverSuppliesMissingException|null $shortage warum es nicht geht, wenn nur ein Stopp ohne Vorrat im Weg ist
     */
    private function detour(array $ships, Planet $source, Planet $target, Player $owner, float $speed, Drives $drives, int $room, DateTimeImmutable $now, ?int $back, ?StopoverSuppliesMissingException &$shortage): ?RoundTrip
    {
        $first = [];
        foreach ($this->planner->ownPlanets($owner) as $planet) {
            if ($planet !== $target) {
                $first[] = $this->planner->flight($target, $planet, $owner, $speed)->supplies();
            }
        }
        sort($first);
        $loaded = $this->loaded($ships, $room);
        foreach (array_unique($back === null ? $first : [$back, ...$first]) as $back) {
            try {
                $out = $this->router->tradeRoute($loaded, $source, $target, $owner, $speed, $now, reserve: $back, fullTanks: true);
                $arrived = array_map(fn (Ship $ship): Ship => $this->withTank($ship, $back), $ships);
                $this->router->tradeRoute($arrived, $target, $source, $owner, $speed, $now, refuel: false);
            } catch (StopoverSuppliesMissingException $e) {
                $shortage ??= $e;
                continue;
            } catch (FlightOutOfRangeException|JumpRangeExceededException|InsufficientShipSuppliesException) {
                continue;
            }
            $trip = $this->trip($out, $ships, $drives, $back);
            if ($trip->supplyCargo <= $room) {
                return self::dependingOnStops($trip);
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

    /**
     * @param list<Ship> $ships ohne Fracht
     *
     * @return list<Ship> der erste Transporter mit so viel von jedem Vorrat an Bord
     */
    private function loaded(array $ships, int $amount): array
    {
        if ($amount > 0) {
            $ships[0] = $ships[0]->detachedCopy();
            foreach (Ship::TANK_RESOURCES as $type) {
                $this->stock->grantCargo($ships[0], $type, $amount);
            }
        }

        return $ships;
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
