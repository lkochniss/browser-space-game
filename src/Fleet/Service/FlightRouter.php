<?php

declare(strict_types=1);

namespace App\Fleet\Service;

use App\Fleet\Exception\InterSystemTravelLockedException;
use App\Fleet\Exception\JumpRangeExceededException;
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
        $leg = function (?Planet $from, Planet $to) use ($ships, $origin, $target, $owner, $speed, $lastOwnPlanet, $drives, &$home): FlightPlan {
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

        $legs = $this->search($origin, $target, $this->stopovers($origin, $target, $owner), $leg);
        if ($legs === null) {
            // Wirft den Grund.
            $legs = [new FlightLeg($target, $leg($origin, $target))];
        }

        return new FlightRoute($legs, $home ?? 0, $oneWay ? 0 : $this->wayBack($legs, $origin, $owner, $speed, $drives));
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
