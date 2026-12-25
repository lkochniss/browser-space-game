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
use App\Ship\ValueObject\FleetSupplies;

/**
 * T-307: Schnellste Route zum Ziel, bei Gleichstand die mit weniger Stopps. Zwischenstopps sind nur eigene Planeten.
 *
 * Jede Etappe muss in Sprungweite liegen und in die Tanks aller Schiffe passen (T-328: oder in die Fracht). Ob die Bestände der Planeten reichen,
 * zählt nicht: am Abflugort wird dann abgelehnt, an einem Zwischenstopp gewartet. Nur wo nicht getankt werden kann
 * (Start von einem fremden oder freien Planeten), gilt der Inhalt des Tanks.
 *
 * T-328: Transporter der Flotte decken mit ihrer Fracht, was die Tanks nicht fassen. Sie wird unterwegs nicht nachgeladen und muss
 * darum für alle Etappen zusammen reichen.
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
        // T-328: Jede Etappe ist mit der ganzen Fracht geprüft, zusammen brauchen sie vielleicht mehr davon.
        $fleet = FleetSupplies::of($ships, $drives);
        if ($legs !== null && $fleet->hasCargo()) {
            $fly = static function (FleetSupplies $supplies, ?Planet $from, Planet $to, int $used) use ($owner, $target, &$home): FleetSupplies {
                $total = $used + ($to === $target ? $home ?? 0 : 0);

                return $supplies->refuel($from?->isOwnedBy($owner) === true ? null : [], $total)->fly($total);
            };
            if ($this->shortageOn($legs, $origin, $fleet, $fly) !== null) {
                $legs = $this->searchSupplied($origin, $target, $this->stopovers($origin, $target, $owner), $fleet, $leg, $fly);
            }
        }
        if ($legs === null) {
            // Wirft den Grund.
            $legs = [new FlightLeg($target, $leg($origin, $target))];
        }

        return new FlightRoute(
            $legs,
            $home ?? 0,
            $oneWay ? 0 : $this->wayBack($legs, $origin, $owner, $speed, $drives),
            $this->laterCargo($legs, $ships, $drives, $home ?? 0),
        );
    }

    /**
     * T-317: Schnellste Route ohne Heimweg, auf der jeder Stopp jetzt genug zum Nachtanken hat. Was das Schiff von einem Stopp
     * zum nächsten im Tank behält, zählt mit, spätere Produktion nicht.
     *
     * @param iterable<Ship>     $ships    T-328: Kolonieschiff und Begleiter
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
        iterable $ships,
        ?Planet $origin,
        Planet $target,
        Player $owner,
        float $speed,
        ?Planet $lastOwnPlanet = null,
        array $reserved = [],
        bool $underway = false,
    ): FlightRoute {
        $fastest = $this->route($ships, $origin, $target, $owner, $speed, $lastOwnPlanet, oneWay: true);

        $drives = $this->drives->drivesOf($owner);
        $fly = function (FleetSupplies $supplies, ?Planet $from, Planet $to, int $used) use ($origin, $owner, $reserved, $underway): FleetSupplies {
            // Der Start tankt höchstens bis zum Ziel (`FlightRoute::firstTopUp()`), das ändert nichts daran, welche Etappen gehen.
            $after = $supplies->refuel($this->tanks->stockOf($from, $owner, $from === $origin ? $reserved : []), $used)->fly($used);

            return $from === $origin && !$underway ? $after->withoutDebt() : $after;
        };
        $fleet = FleetSupplies::of($ships, $drives);

        $shortage = $this->shortageOn($fastest->legs, $origin, $fleet, $fly);
        if ($shortage === null) {
            return $fastest;
        }

        $home = 0;
        $leg = $this->legPlanner($ships, $origin, $target, $owner, $speed, $lastOwnPlanet, $drives, $home);
        $legs = $this->searchSupplied($origin, $target, $this->stopovers($origin, $target, $owner), $fleet, $leg, $fly);

        return $legs === null ? throw $shortage : new FlightRoute($legs, 0, 0, $this->laterCargo($legs, $ships, $drives, 0));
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
     * @param \Closure(?Planet, Planet): FlightPlan             $leg
     * @param \Closure(FleetSupplies, ?Planet, Planet, int): FleetSupplies $fly Tanks und Fracht nach der Etappe
     *
     * @return non-empty-list<FlightLeg>|null
     */
    private function searchSupplied(?Planet $origin, Planet $target, array $stopovers, FleetSupplies $supplies, \Closure $leg, \Closure $fly): ?array
    {
        $planets = [...$stopovers, $target];
        /** @var array<string, FlightPlan|null> $flights */
        $flights = [];
        /** @var list<array{float, list<FlightLeg>, FleetSupplies, array<int, true>}> $open Dauer, Etappen, Tank, besuchte Stopps */
        $open = [[0.0, [], $supplies, []]];
        /** @var array<int, list<array{FleetSupplies, array<int, true>}>> $done Tank und besuchte Stopps je Planet */
        $done = [];

        while ($open !== []) {
            $next = array_key_first($open);
            foreach ($open as $key => $way) {
                if ($this->isBetter($way, $open[$next])) {
                    $next = $key;
                }
            }
            [$seconds, $legs, $supplies, $visited] = $open[$next];
            unset($open[$next]);

            $at = array_key_last($visited) ?? -1;
            $from = $legs === [] ? $origin : $legs[count($legs) - 1]->target;
            if ($from === $target) {
                return $legs;
            }
            foreach ($done[$at] ?? [] as [$others, $otherVisited]) {
                if (array_diff_key($otherVisited, $visited) === [] && $others->holdsAtLeast($supplies)) {
                    continue 2;
                }
            }
            $done[$at][] = [$supplies, $visited];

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
                $after = $fly($supplies, $from, $planet, $flight->supplies());
                if ($after->missing() === []) {
                    $open[] = [$seconds + $flight->exactSeconds, [...$legs, new FlightLeg($planet, $flight)], $after, $visited + [$key => true]];
                }
            }
        }

        return null;
    }

    /**
     * Der erste Halt der Route, an dem der Bestand für die nächste Etappe nicht reicht.
     *
     * @param list<FlightLeg> $legs
     * @param \Closure(FleetSupplies, ?Planet, Planet, int): FleetSupplies $fly
     */
    private function shortageOn(array $legs, ?Planet $origin, FleetSupplies $supplies, \Closure $fly): ?StopoverSuppliesMissingException
    {
        $from = $origin;
        foreach ($legs as $leg) {
            $supplies = $fly($supplies, $from, $leg->target, $leg->flight->supplies());
            $missing = $supplies->missing();
            if ($from !== null && $missing !== []) {
                return new StopoverSuppliesMissingException($from, $missing);
            }
            $from = $leg->target;
        }

        return null;
    }

    /**
     * T-328: Fracht, die nach der ersten Etappe auch mit vollen Tanks nötig ist. Sonst nähme ein leerer Stopp sie vorher weg und die
     * Flotte käme später nicht weiter.
     *
     * @param non-empty-list<FlightLeg> $legs
     * @param iterable<Ship>            $ships
     */
    private function laterCargo(array $legs, iterable $ships, Drives $drives, int $reserve): int
    {
        $need = 0;
        foreach (array_slice($legs, 1) as $leg) {
            $need += $this->tanks->cargoNeed($ships, $drives, $leg->flight->supplies() + ($leg === $legs[count($legs) - 1] ? $reserve : 0));
        }

        return $need;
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
