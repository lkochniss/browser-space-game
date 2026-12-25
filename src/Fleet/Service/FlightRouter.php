<?php

declare(strict_types=1);

namespace App\Fleet\Service;

use App\Fleet\Exception\InterSystemTravelLockedException;
use App\Fleet\Exception\JumpRangeExceededException;
use App\Fleet\Exception\StopoverSuppliesMissingException;
use App\Fleet\ValueObject\Drives;
use App\Fleet\ValueObject\FlightLeg;
use App\Fleet\ValueObject\FlightPlan;
use App\Fleet\ValueObject\FlightRoute;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\Ship\Exception\FlightOutOfRangeException;
use App\Ship\Exception\InsufficientShipSuppliesException;
use App\Ship\Model\Ship;
use App\Ship\Service\ShipTankService;

/**
 * T-307: Schnellste Route zum Ziel, bei Gleichstand die mit weniger Stopps. Zwischenstopps sind nur eigene Planeten.
 *
 * Jede Etappe muss in Sprungweite liegen und in die Tanks aller Schiffe passen. Ob die Bestände der Planeten reichen,
 * zählt nicht: am Abflugort wird dann abgelehnt, an einem Zwischenstopp gewartet. Nur wo nicht getankt werden kann
 * (Start von einem fremden oder freien Planeten), gilt der Inhalt des Tanks.
 *
 * T-317: Für Kolonieschiffe zählen die Bestände der Stopps, siehe `suppliedRoute()`.
 */
readonly class FlightRouter
{
    /** Zeitunterschied in Sekunden, der als Gleichstand gilt (Rundung). */
    private const SAME_TIME = 0.01;

    public function __construct(
        private FlightPlanner $planner,
        private DriveService $drives,
        private ShipTankService $tanks,
    ) {
    }

    /**
     * @param iterable<Ship> $ships
     * @param bool           $oneWay Kolonieschiff: es kommt nicht zurück und braucht keinen Heimweg
     *
     * @throws InterSystemTravelLockedException
     * @throws JumpRangeExceededException
     * @throws FlightOutOfRangeException
     * @throws InsufficientShipSuppliesException Ohne Route der Grund, warum es auch direkt nicht geht
     */
    public function route(
        iterable $ships,
        ?Planet $origin,
        Planet $target,
        Player $owner,
        float $speed,
        ?Planet $lastOwnPlanet = null,
        bool $oneWay = false,
    ): FlightRoute {
        $drives = $this->drives->drivesOf($owner);
        $home = $oneWay ? 0 : null;
        $leg = $this->legPlanner($ships, $origin, $target, $owner, $speed, $lastOwnPlanet, $drives, $home);

        $legs = $this->search($origin, $target, $this->stopovers($origin, $target, $owner), $leg);
        if ($legs === null) {
            // Wirft den Grund.
            $legs = [new FlightLeg($target, $leg($origin, $target))];
        }

        return new FlightRoute($legs, $home ?? 0, $oneWay ? 0 : $this->wayBack($legs, $origin, $owner, $speed, $drives));
    }

    /**
     * T-317: Schnellste Route ohne Heimweg, auf der jeder Stopp jetzt genug zum Nachtanken hat. Was das Schiff von einem Stopp
     * zum nächsten im Tank behält, zählt mit, spätere Produktion nicht.
     *
     * @param array<string, int> $reserved ResourceType-Wert => Menge, die beim Start nicht in den Tank darf (Vorräte der Siedler)
     * @param bool               $underway Das Schiff steht schon an einem Stopp: auch dort muss der Bestand reichen. Beim Start prüft
     *                                     den Abflugort der Aufrufer
     *
     * @throws InterSystemTravelLockedException
     * @throws JumpRangeExceededException
     * @throws FlightOutOfRangeException
     * @throws InsufficientShipSuppliesException
     * @throws StopoverSuppliesMissingException Nennt den ersten Stopp der schnellsten Route, dem etwas fehlt
     */
    public function suppliedRoute(
        Ship $ship,
        ?Planet $origin,
        Planet $target,
        Player $owner,
        float $speed,
        ?Planet $lastOwnPlanet = null,
        array $reserved = [],
        bool $underway = false,
    ): FlightRoute {
        $fastest = $this->route([$ship], $origin, $target, $owner, $speed, $lastOwnPlanet, oneWay: true);

        $drives = $this->drives->drivesOf($owner);
        $capacity = $drives->tankTicks($ship->getType());
        $fly = function (array $tank, ?Planet $from, int $supplies) use ($origin, $owner, $capacity, $reserved, $underway): array {
            $tank = $this->tankAfterLeg($tank, $from, $owner, $capacity, $supplies, $from === $origin ? $reserved : []);

            return $from === $origin && !$underway ? array_map(static fn (int $level): int => max(0, $level), $tank) : $tank;
        };
        $tank = [];
        foreach (Ship::TANK_RESOURCES as $type) {
            $tank[$type->value] = $ship->getSupply($type);
        }

        $shortage = $this->shortageOn($fastest, $origin, $tank, $fly);
        if ($shortage === null) {
            return $fastest;
        }

        $home = 0;
        $leg = $this->legPlanner([$ship], $origin, $target, $owner, $speed, $lastOwnPlanet, $drives, $home);
        $legs = $this->searchSupplied($origin, $target, $this->stopovers($origin, $target, $owner), $tank, $leg, $fly);

        return $legs === null ? throw $shortage : new FlightRoute($legs, 0, 0);
    }

    /**
     * Prüft und berechnet eine einzelne Etappe.
     *
     * @param iterable<Ship> $ships
     * @param int|null       $home Verbrauch vom Ziel nach Hause, NULL: wird bei Bedarf berechnet
     *
     * @return \Closure(?Planet, Planet): FlightPlan
     */
    private function legPlanner(
        iterable $ships,
        ?Planet $origin,
        Planet $target,
        Player $owner,
        float $speed,
        ?Planet $lastOwnPlanet,
        Drives $drives,
        ?int &$home,
    ): \Closure {
        return function (?Planet $from, Planet $to) use ($ships, $origin, $target, $owner, $speed, $lastOwnPlanet, $drives, &$home): FlightPlan {
            $flight = $this->planner->flight($from, $to, $owner, $speed, $drives);
            $this->planner->assertInJumpRange($from, $to, $owner, $lastOwnPlanet, $drives);
            $reserve = $to === $target ? $home ??= $this->planner->suppliesHome($target, $owner, $speed) : 0;
            if ($from?->isOwnedBy($owner) === true) {
                $this->tanks->assertInRange($ships, $drives, $flight->supplies(), $reserve, $from === $origin);
            } else {
                $this->tanks->assertCovered($ships, $from, $owner, $flight->supplies(), $reserve);
            }

            return $flight;
        };
    }

    /**
     * Dijkstra über Dauer, dann Zahl der Etappen.
     *
     * @param list<Planet>                       $stopovers
     * @param \Closure(?Planet, Planet): FlightPlan $leg
     *
     * @return non-empty-list<FlightLeg>|null
     */
    private function search(?Planet $origin, Planet $target, array $stopovers, \Closure $leg): ?array
    {
        $open = [...$stopovers, $target];
        /** @var array<int, array{float, non-empty-list<FlightLeg>}> $best Dauer und Etappen bis zu jedem offenen Planeten */
        $best = [];
        $from = $origin;
        $seconds = 0.0;
        $legs = [];

        while (true) {
            foreach ($open as $key => $planet) {
                try {
                    $flight = $leg($from, $planet);
                } catch (InterSystemTravelLockedException|JumpRangeExceededException|FlightOutOfRangeException|InsufficientShipSuppliesException) {
                    continue;
                }
                $candidate = [$seconds + $flight->exactSeconds, [...$legs, new FlightLeg($planet, $flight)]];
                if (!isset($best[$key]) || $this->isBetter($candidate, $best[$key])) {
                    $best[$key] = $candidate;
                }
            }

            $next = null;
            foreach ($best as $key => $candidate) {
                if (isset($open[$key]) && ($next === null || $this->isBetter($candidate, $best[$next]))) {
                    $next = $key;
                }
            }
            if ($next === null) {
                return null;
            }
            [$seconds, $legs] = $best[$next];
            $from = $open[$next];
            if ($from === $target) {
                return $legs;
            }
            unset($open[$next]);
        }
    }

    /**
     * Wie `search()`, aber mit Tankinhalt: ein langsamerer Weg zu einem Stopp bleibt im Rennen, wenn er dort mehr im Tank hat oder
     * einen Planeten noch nicht angeflogen hat. Jeder Stopp kommt höchstens einmal vor, sein Bestand zählt nur einmal.
     *
     * @param list<Planet>                                      $stopovers
     * @param array<string, int>                                $tank
     * @param \Closure(?Planet, Planet): FlightPlan             $leg
     * @param \Closure(array<string, int>, ?Planet, int): array<string, int> $fly Tank nach der Etappe, negativ was fehlt
     *
     * @return non-empty-list<FlightLeg>|null
     */
    private function searchSupplied(?Planet $origin, Planet $target, array $stopovers, array $tank, \Closure $leg, \Closure $fly): ?array
    {
        $planets = [...$stopovers, $target];
        /** @var array<string, FlightPlan|null> $flights */
        $flights = [];
        /** @var list<array{float, list<FlightLeg>, array<string, int>, array<int, true>}> $open Dauer, Etappen, Tank, besuchte Stopps */
        $open = [[0.0, [], $tank, []]];
        /** @var array<int, list<array{array<string, int>, array<int, true>}>> $done Tank und besuchte Stopps je Planet */
        $done = [];

        while ($open !== []) {
            $next = array_key_first($open);
            foreach ($open as $key => $way) {
                if ($this->isBetter($way, $open[$next])) {
                    $next = $key;
                }
            }
            [$seconds, $legs, $tank, $visited] = $open[$next];
            unset($open[$next]);

            $at = array_key_last($visited) ?? -1;
            $from = $legs === [] ? $origin : $legs[count($legs) - 1]->target;
            if ($from === $target) {
                return $legs;
            }
            foreach ($done[$at] ?? [] as [$otherTank, $otherVisited]) {
                if (array_diff_key($otherVisited, $visited) === [] && self::holdsAtLeast($otherTank, $tank)) {
                    continue 2;
                }
            }
            $done[$at][] = [$tank, $visited];

            foreach ($planets as $key => $planet) {
                if (isset($visited[$key])) {
                    continue;
                }
                $pair = $at . ':' . $key;
                if (!array_key_exists($pair, $flights)) {
                    try {
                        $flights[$pair] = $leg($from, $planet);
                    } catch (InterSystemTravelLockedException|JumpRangeExceededException|FlightOutOfRangeException|InsufficientShipSuppliesException) {
                        $flights[$pair] = null;
                    }
                }
                $flight = $flights[$pair];
                if ($flight === null) {
                    continue;
                }
                $after = $fly($tank, $from, $flight->supplies());
                if (min($after) >= 0) {
                    $open[] = [$seconds + $flight->exactSeconds, [...$legs, new FlightLeg($planet, $flight)], $after, $visited + [$key => true]];
                }
            }
        }

        return null;
    }

    /**
     * Der erste Halt der Route, an dem der Bestand für die nächste Etappe nicht reicht.
     *
     * @param array<string, int> $tank
     * @param \Closure(array<string, int>, ?Planet, int): array<string, int> $fly
     */
    private function shortageOn(FlightRoute $route, ?Planet $origin, array $tank, \Closure $fly): ?StopoverSuppliesMissingException
    {
        $from = $origin;
        foreach ($route->legs as $leg) {
            $tank = $fly($tank, $from, $leg->flight->supplies());
            $missing = array_map(abs(...), array_filter($tank, static fn (int $level): bool => $level < 0));
            if ($from !== null && $missing !== []) {
                return new StopoverSuppliesMissingException($from, $missing);
            }
            $from = $leg->target;
        }

        return null;
    }

    /**
     * Tankt so viel wie möglich und fliegt. Der Start tankt höchstens bis zum Ziel (`FlightRoute::firstTopUp()`), das ändert nichts
     * daran, welche Etappen gehen.
     *
     * @param array<string, int> $tank
     * @param array<string, int> $reserved
     *
     * @return array<string, int> negativ: was für die Etappe fehlt
     */
    private function tankAfterLeg(array $tank, ?Planet $from, Player $owner, int $capacity, int $supplies, array $reserved): array
    {
        foreach (Ship::TANK_RESOURCES as $type) {
            $level = $tank[$type->value];
            $stock = $from?->isOwnedBy($owner) === true
                ? max(0, $from->getResourceAmount($type) - ($reserved[$type->value] ?? 0))
                : 0;
            // Ein überfüllter Tank (alte Spielstände) bleibt, wie er ist.
            $tank[$type->value] = max($level, min($capacity, $level + $stock)) - $supplies;
        }

        return $tank;
    }

    /**
     * @param array<string, int> $a
     * @param array<string, int> $b
     */
    private static function holdsAtLeast(array $a, array $b): bool
    {
        foreach ($b as $resource => $level) {
            if ($a[$resource] < $level) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array{float, list<FlightLeg>} $a
     * @param array{float, list<FlightLeg>} $b
     */
    private function isBetter(array $a, array $b): bool
    {
        return abs($a[0] - $b[0]) > self::SAME_TIME ? $a[0] < $b[0] : count($a[1]) < count($b[1]);
    }

    /**
     * Bei gleicher Dauer und Zahl gewinnt der Planet mit den meisten Tankvorräten, dann der Heimatplanet, dann die ID.
     *
     * @return list<Planet>
     */
    private function stopovers(?Planet $origin, Planet $target, Player $owner): array
    {
        $planets = array_filter(
            $this->planner->ownPlanets($owner),
            static fn (Planet $planet): bool => $planet !== $origin && $planet !== $target,
        );
        $stock = static fn (Planet $planet): int => min(array_map($planet->getResourceAmount(...), Ship::TANK_RESOURCES));
        usort($planets, static fn (Planet $a, Planet $b): int => [$stock($b), $b->isHomePlanet(), (string) $a->getId()]
            <=> [$stock($a), $a->isHomePlanet(), (string) $b->getId()]);

        return $planets;
    }

    /** @param non-empty-list<FlightLeg> $legs */
    private function wayBack(array $legs, ?Planet $origin, Player $owner, float $speed, Drives $drives): int
    {
        $lastPort = count($legs) === 1 ? $origin : $legs[count($legs) - 2]->target;

        return $lastPort?->isOwnedBy($owner) === true
            ? $this->planner->flight($legs[count($legs) - 1]->target, $lastPort, $owner, $speed, $drives)->supplies()
            : 0;
    }
}
