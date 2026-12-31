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
use App\Fleet\ValueObject\RouteName;
use App\Planet\Model\Planet;
use App\Planet\Service\StorageRoomService;
use App\Player\Model\Player;
use App\Ship\Exception\FlightOutOfRangeException;
use App\Ship\Exception\InsufficientShipSuppliesException;
use App\Ship\Model\Ship;
use App\Ship\Service\ShipTankService;
use App\Ship\ValueObject\FleetSupplies;
use App\SolarSystem\Model\SolarSystem;
use DateTimeImmutable;

/**
 * T-307: Schnellste Route zum Ziel, bei Gleichstand die mit weniger Stopps. Zwischenstopps sind nur eigene Planeten.
 *
 * Jeder Sprung einer Etappe muss in Sprungweite liegen (T-333), und die Etappe muss in die Tanks aller Schiffe passen (T-328: oder in die Fracht). Ob die Bestände der Planeten reichen,
 * zählt nicht: am Abflugort wird dann abgelehnt, an einem Zwischenstopp gewartet. Nur wo nicht getankt werden kann
 * (Start von einem fremden oder freien Planeten), gilt der Inhalt des Tanks.
 *
 * T-328: Transporter der Flotte decken mit ihrer Fracht, was die Tanks nicht fassen. Sie wird unterwegs nicht nachgeladen und muss
 * darum für alle Etappen zusammen reichen.
 *
 * T-333: Ein System als Start oder Ziel steht für seinen Rand, dort wird nie getankt.
 *
 * T-317: Für Kolonieschiffe zählen die Bestände der Stopps, siehe `suppliedRoute()`.
 *
 * T-379: Für Handelsrouten zählt, was die Stopps haben oder herstellen, siehe `tradeRoute()`.
 *
 * T-332: `suggestions()` schlägt mehrere Routen vor, `via()` prüft eine gewählte.
 */
readonly class FlightRouter
{
    /** Zeitunterschied in Sekunden, der als Gleichstand gilt (Rundung). */
    private const SAME_TIME = 0.01;

    /** T-332: So viele Stopps mehr als nötig darf die Route mit dem größten Überschuss haben. Hält auch die Suche klein. */
    private const EXTRA_STOPS = 2;

    public function __construct(
        private FlightPlanner $planner,
        private DriveService $drives,
        private ShipTankService $tanks,
        private StorageRoomService $storageRoom,
        private StopoverSupplyService $stopoverSupplies,
    ) {
    }

    /**
     * @param iterable<Ship> $ships
     * @param bool           $oneWay Kolonieschiff: es kommt nicht zurück und braucht keinen Heimweg
     * @param int|null       $reserve T-358: Vorrat, der am Ziel übrig sein muss. NULL: der Heimweg
     * @param bool           $refuel  T-358: FALSE: am Abflugort wird nicht getankt, auch wenn er eigen ist
     *
     * @throws InterSystemTravelLockedException
     * @throws JumpRangeExceededException
     * @throws FlightOutOfRangeException
     * @throws InsufficientShipSuppliesException Ohne Route der Grund, warum es auch direkt nicht geht
     */
    public function route(
        iterable $ships,
        Planet|SolarSystem|null $origin,
        Planet|SolarSystem $target,
        Player $owner,
        float $speed,
        bool $oneWay = false,
        ?int $reserve = null,
        bool $refuel = true,
    ): FlightRoute {
        try {
            return $this->fastestRoute($ships, $origin, $target, $owner, $speed, $oneWay, $reserve, $refuel);
        } catch (FlightOutOfRangeException|InsufficientShipSuppliesException $e) {
            throw self::isOwn($target, $owner) ? $e->forOwnTarget() : $e;
        }
    }

    /**
     * @see route()
     *
     * @param iterable<Ship> $ships
     */
    private function fastestRoute(
        iterable $ships,
        Planet|SolarSystem|null $origin,
        Planet|SolarSystem $target,
        Player $owner,
        float $speed,
        bool $oneWay,
        ?int $reserve,
        bool $refuel,
    ): FlightRoute {
        $drives = $this->drives->drivesOf($owner);
        $home = $oneWay ? 0 : $reserve;
        $leg = $this->legPlanner($ships, $origin, $target, $owner, $speed, $drives, $home, $refuel);

        $legs = $this->search($origin, $target, $this->stopovers($origin, $target, $owner), $leg);
        // T-328: Jede Etappe ist mit der ganzen Fracht geprüft, zusammen brauchen sie vielleicht mehr davon.
        $fleet = FleetSupplies::of($ships, $drives);
        if ($legs !== null && $fleet->hasCargo()) {
            $fly = $this->cargoFlight($target, $owner, $home, $refuel ? null : $origin);
            if ($this->shortageOn($legs, $origin, $fleet, $fly) !== null) {
                $legs = $this->searchSupplied($origin, $target, $this->stopovers($origin, $target, $owner), $fleet, $leg, $fly);
            }
        }
        if ($legs === null) {
            // Wirft den Grund.
            $legs = [new FlightLeg($target, $leg($origin, $target))];
        }

        return $this->build($legs, $ships, $origin, $owner, $speed, $drives, $oneWay ? null : $home ?? 0);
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
        Planet|SolarSystem|null $origin,
        Planet|SolarSystem $target,
        Player $owner,
        float $speed,
        array $reserved = [],
        bool $underway = false,
    ): FlightRoute {
        $fastest = $this->route($ships, $origin, $target, $owner, $speed, oneWay: true);

        $drives = $this->drives->drivesOf($owner);
        $fly = $this->suppliedFlight($origin, $owner, $reserved, $underway);
        $fleet = FleetSupplies::of($ships, $drives);

        $shortage = $this->shortageOn($fastest->legs, $origin, $fleet, $fly);
        if ($shortage === null) {
            return $fastest;
        }

        $home = 0;
        $leg = $this->legPlanner($ships, $origin, $target, $owner, $speed, $drives, $home);
        $legs = $this->searchSupplied($origin, $target, $this->stopovers($origin, $target, $owner), $fleet, $leg, $fly);

        return $legs === null ? throw $shortage : $this->build($legs, $ships, $origin, $owner, $speed, $drives, null);
    }

    /**
     * T-379: Schnellste Route einer Handelsroute, auf der jeder Stopp zum Nachtanken hat oder herstellt, was dort fehlt. Sonst wartete
     * das Schiff dort ohne Ende. Fehlt nur am Abflugort Vorrat, gilt sie trotzdem: dort wartet die Route.
     *
     * @param iterable<Ship> $ships
     * @param int|null       $reserve   wie in `route()`
     * @param bool           $refuel    wie in `route()`
     * @param bool           $fullTanks Aus der Fracht kommt nur, was volle Tanks nicht fassen (`RoundTripPlanner`). Sonst zählt die ganze
     *                                  Fracht mit, wie beim Start
     * @param bool           $underway  Das Schiff steht schon an einem Stopp: auch dort muss der Vorrat reichen
     *
     * @throws InterSystemTravelLockedException
     * @throws JumpRangeExceededException
     * @throws FlightOutOfRangeException
     * @throws InsufficientShipSuppliesException
     * @throws StopoverSuppliesMissingException Nennt den ersten Stopp der schnellsten Route, dem etwas fehlt
     */
    public function tradeRoute(
        iterable $ships,
        Planet|SolarSystem|null $origin,
        Planet $target,
        Player $owner,
        float $speed,
        DateTimeImmutable $now,
        ?int $reserve = null,
        bool $refuel = true,
        bool $fullTanks = false,
        bool $underway = false,
    ): FlightRoute {
        $fastest = $this->route($ships, $origin, $target, $owner, $speed, reserve: $reserve, refuel: $refuel);
        if ($fastest->stops() === [] && !$underway) {
            return $fastest;
        }
        $drives = $this->drives->drivesOf($owner);
        $home = $fastest->reserve;
        $fly = $this->tradeFlight($ships, $origin, $target, $owner, $drives, $home, $now, $refuel, $fullTanks, $underway);
        $fleet = FleetSupplies::of($ships, $drives);
        $shortage = $this->tradeShortageOn($fastest, $origin, $fleet, $drives, $ships, $fly, $fullTanks);
        if ($shortage === null) {
            return $fastest->dependingOnStops();
        }

        $leg = $this->legPlanner($ships, $origin, $target, $owner, $speed, $drives, $home, $refuel);
        $legs = $this->searchSupplied($origin, $target, $this->stopovers($origin, $target, $owner), $fleet, $leg, $fly);

        return $legs === null ? throw $shortage : $this->build($legs, $ships, $origin, $owner, $speed, $drives, $home)->dependingOnStops();
    }

    /**
     * T-379: Der erste Stopp dieser Route, der nicht hat oder herstellt, was dort fehlt. NULL: das Schiff kommt durch.
     *
     * @param iterable<Ship>          $ships
     * @param bool                    $fullTanks   wie in `tradeRoute()`
     * @param array<string, int>|null $originStock ResourceType-Wert => was der Abflugort für die Tanks hat, NULL: genug
     */
    public function tradeShortage(
        iterable $ships,
        Planet|SolarSystem|null $origin,
        FlightRoute $route,
        Player $owner,
        DateTimeImmutable $now,
        bool $refuel = true,
        bool $fullTanks = false,
        ?array $originStock = null,
    ): ?StopoverSuppliesMissingException {
        if ($route->stops() === []) {
            return null;
        }
        $drives = $this->drives->drivesOf($owner);
        $fly = $this->tradeFlight($ships, $origin, $route->destination(), $owner, $drives, $route->reserve, $now, $refuel, $fullTanks, false, $originStock);

        return $this->tradeShortageOn($route, $origin, FleetSupplies::of($ships, $drives), $drives, $ships, $fly, $fullTanks);
    }

    /**
     * T-332: Die schnellste Route, die mit dem größten Überschuss und die mit den wenigsten Stopps, jede nur einmal und mit allen
     * ihren Namen, die schnellste zuerst. Mit getankten Mengen (`FlightRoute::$refuels`). Ob der Bestand am Abflugort für die
     * übrigen reicht, prüft der Aufrufer.
     *
     * Der größte Überschuss gilt unter den Routen mit höchstens `EXTRA_STOPS` Stopps mehr als nötig.
     *
     * @param iterable<Ship>          $ships
     * @param array<string, int>|null $colonyReserved Kolonieflug, nur versorgte Routen: Menge, die beim Start nicht in den Tank darf. NULL: normaler Flug
     *
     * @return non-empty-list<FlightRoute>
     *
     * @throws InterSystemTravelLockedException
     * @throws JumpRangeExceededException
     * @throws FlightOutOfRangeException
     * @throws InsufficientShipSuppliesException
     * @throws StopoverSuppliesMissingException
     */
    public function suggestions(
        iterable $ships,
        Planet|SolarSystem|null $origin,
        Planet|SolarSystem $target,
        Player $owner,
        float $speed,
        ?array $colonyReserved = null,
    ): array {
        $fastest = $colonyReserved === null
            ? $this->route($ships, $origin, $target, $owner, $speed)
            : $this->suppliedRoute($ships, $origin, $target, $owner, $speed, $colonyReserved);
        $fastest = $this->tanks->withSupplyUse($ships, $origin, $owner, $fastest, $colonyReserved ?? []);
        if ($fastest->stops() === []) {
            return [$fastest->named(...RouteName::cases())];
        }

        $drives = $this->drives->drivesOf($owner);
        $home = $colonyReserved === null ? null : 0;
        $leg = $this->legPlanner($ships, $origin, $target, $owner, $speed, $drives, $home);
        $fly = $colonyReserved === null
            ? $this->cargoFlight($target, $owner, $home)
            : $this->suppliedFlight($origin, $owner, $colonyReserved, false);

        /** @var FlightRoute|null $fewest */
        $fewest = null;
        $surplus = $fastest;
        foreach ($this->allRoutes($origin, $target, $this->stopovers($origin, $target, $owner), FleetSupplies::of($ships, $drives), $leg, $fly, static function () use (&$surplus): int {
            return $surplus->surplus();
        }) as $legs) {
            $route = $this->tanks->withSupplyUse(
                $ships,
                $origin,
                $owner,
                $this->build($legs, $ships, $origin, $owner, $speed, $drives, $colonyReserved === null ? $home ?? 0 : null),
                $colonyReserved ?? [],
            );
            if ($fewest === null || (count($legs) === count($fewest->legs) && $this->isFaster($route, $fewest))) {
                $fewest = $route;
            }
            if ($route->surplus() > $surplus->surplus() || ($route->surplus() === $surplus->surplus() && $this->isFaster($route, $surplus))) {
                $surplus = $route;
            }
        }
        if ($fewest === null || count($fewest->legs) === count($fastest->legs)) {
            $fewest = $fastest;
        }

        $routes = [];
        $names = [];
        foreach ([[$fastest, RouteName::FASTEST], [$surplus, RouteName::SURPLUS], [$fewest, RouteName::FEWEST_STOPS]] as [$route, $name]) {
            $key = implode(',', $route->stopIds());
            $routes[$key] ??= $route;
            $names[$key][] = $name;
        }

        return array_map(static fn (FlightRoute $route, array $named): FlightRoute => $route->named(...$named), array_values($routes), array_values($names));
    }

    /**
     * T-332: Die Route über genau diese Stopps. NULL, wenn sie nicht geht: eine Etappe ist zu weit, die Fracht reicht nicht oder
     * (nur `$supplied`) einem Stopp fehlt heute Vorrat.
     *
     * @param iterable<Ship>     $ships
     * @param list<Planet>       $stops    eigene Planeten
     * @param array<string, int> $reserved wie in `suppliedRoute()`
     */
    public function via(
        iterable $ships,
        Planet|SolarSystem|null $origin,
        array $stops,
        Planet|SolarSystem $target,
        Player $owner,
        float $speed,
        bool $oneWay = false,
        bool $supplied = false,
        array $reserved = [],
        bool $underway = false,
    ): ?FlightRoute {
        $drives = $this->drives->drivesOf($owner);
        $home = $oneWay ? 0 : null;
        $leg = $this->legPlanner($ships, $origin, $target, $owner, $speed, $drives, $home);

        $legs = [];
        $from = $origin;
        $places = [];
        foreach ([$origin, ...$stops, $target] as $place) {
            // Auch ein doppelter Stopp: sein Bestand zählte zweimal.
            if (in_array($place, $places, true)) {
                return null;
            }
            $places[] = $place;
        }
        try {
            foreach ([...$stops, $target] as $to) {
                $legs[] = new FlightLeg($to, $leg($from, $to));
                $from = $to;
            }
        } catch (InterSystemTravelLockedException|JumpRangeExceededException|FlightOutOfRangeException|InsufficientShipSuppliesException) {
            return null;
        }

        $fly = $supplied ? $this->suppliedFlight($origin, $owner, $reserved, $underway) : $this->cargoFlight($target, $owner, $home);

        return $this->shortageOn($legs, $origin, FleetSupplies::of($ships, $drives), $fly) === null
            ? $this->build($legs, $ships, $origin, $owner, $speed, $drives, $oneWay ? null : $home ?? 0)
            : null;
    }

    /**
     * @param non-empty-list<FlightLeg> $legs
     * @param iterable<Ship>            $ships
     * @param int|null                  $home  Verbrauch vom Ziel nach Hause, NULL: Kolonieschiff ohne Heimweg
     */
    private function build(array $legs, iterable $ships, Planet|SolarSystem|null $origin, Player $owner, float $speed, Drives $drives, ?int $home): FlightRoute
    {
        return new FlightRoute(
            $legs,
            $home ?? 0,
            $home === null ? 0 : $this->wayBack($legs, $origin, $owner, $speed, $drives),
            $this->tanks->laterCargo($legs, $ships, $drives, $home ?? 0),
        );
    }

    /**
     * Tanks und Fracht nach einer Etappe, wenn jeder eigene Planet genug hat: ob die Fracht für alle Etappen reicht.
     *
     * @param int|null $home Verbrauch vom Ziel nach Hause, gesetzt vom `legPlanner()`
     * @param Planet|SolarSystem|null $dry T-358: hier wird nicht getankt, auch wenn der Planet eigen ist
     *
     * @return \Closure(FleetSupplies, Planet|SolarSystem|null, Planet|SolarSystem, int): FleetSupplies
     */
    private function cargoFlight(Planet|SolarSystem $target, Player $owner, ?int &$home, Planet|SolarSystem|null $dry = null): \Closure
    {
        return static function (FleetSupplies $supplies, Planet|SolarSystem|null $from, Planet|SolarSystem $to, int $used) use ($owner, $target, &$home, $dry): FleetSupplies {
            $total = $used + ($to === $target ? $home ?? 0 : 0);

            return $supplies->refuel(self::isOwn($from, $owner) && $from !== $dry ? null : [], $total)->fly($total);
        };
    }

    /**
     * T-317: Tanks und Fracht nach einer Etappe mit den heutigen Beständen.
     *
     * @param array<string, int> $reserved
     *
     * @return \Closure(FleetSupplies, Planet|SolarSystem|null, Planet|SolarSystem, int): FleetSupplies
     */
    private function suppliedFlight(Planet|SolarSystem|null $origin, Player $owner, array $reserved, bool $underway): \Closure
    {
        return function (FleetSupplies $supplies, Planet|SolarSystem|null $from, Planet|SolarSystem $to, int $used) use ($origin, $owner, $reserved, $underway): FleetSupplies {
            // Der Start tankt höchstens bis zum Ziel (`FlightRoute::firstTopUp()`), das ändert nichts daran, welche Etappen gehen.
            $after = $supplies->refuel($this->tanks->stockOf($from, $owner, $from === $origin ? $reserved : []), $used)->fly($used);

            return $from === $origin && !$underway ? $after->withoutDebt() : $after;
        };
    }

    /**
     * T-379: Tanks und Fracht nach einer Etappe mit dem, was die Stopps haben oder herstellen.
     *
     * @param iterable<Ship>          $ships
     * @param int                     $home        Vorrat, der am Ziel übrig sein muss
     * @param array<string, int>|null $originStock wie in `tradeShortage()`
     *
     * @return \Closure(FleetSupplies, Planet|SolarSystem|null, Planet|SolarSystem, int): FleetSupplies
     */
    private function tradeFlight(
        iterable $ships,
        Planet|SolarSystem|null $origin,
        Planet|SolarSystem $target,
        Player $owner,
        Drives $drives,
        int $home,
        DateTimeImmutable $now,
        bool $refuel,
        bool $fullTanks,
        bool $underway,
        ?array $originStock = null,
    ): \Closure {
        /** @var array<string, array<string, int>> $stocks je Planet */
        $stocks = [];

        return function (FleetSupplies $supplies, Planet|SolarSystem|null $from, Planet|SolarSystem $to, int $used) use ($ships, $origin, $target, $owner, $drives, $home, $now, $refuel, $fullTanks, $underway, $originStock, &$stocks): FleetSupplies {
            $total = $used + ($to === $target ? $home : 0);
            $atOrigin = $from === $origin;
            $stock = match (true) {
                !$from instanceof Planet, !$from->isOwnedBy($owner), $atOrigin && !$refuel => [],
                $atOrigin && !$underway => $originStock,
                default => $stocks[(string) $from->getId()] ??= $this->stopoverSupplies->available($from, $now),
            };
            $tanked = $supplies->refuel($stock, $total);
            if ($fullTanks) {
                $after = $tanked->withCargo($this->tanks->cargoNeed($ships, $drives, $total))->fly($total);
                if ($after->missing() !== [] && (!$atOrigin || $underway)) {
                    return $after;
                }
            }
            $after = $tanked->fly($total);

            return $atOrigin && !$underway ? $after->withoutDebt() : $after;
        };
    }

    /**
     * @param iterable<Ship> $ships
     * @param \Closure(FleetSupplies, Planet|SolarSystem|null, Planet|SolarSystem, int): FleetSupplies $fly aus `tradeFlight()`
     */
    private function tradeShortageOn(
        FlightRoute $route,
        Planet|SolarSystem|null $origin,
        FleetSupplies $supplies,
        Drives $drives,
        iterable $ships,
        \Closure $fly,
        bool $fullTanks,
    ): ?StopoverSuppliesMissingException {
        $from = $origin;
        foreach ($route->legs as $leg) {
            $before = $supplies;
            $supplies = $fly($before, $from, $leg->target, $leg->flight->supplies());
            $missing = $supplies->missing();
            if ($from instanceof Planet && $missing !== []) {
                $total = $leg->flight->supplies() + ($leg->target === $route->destination() ? $route->reserve : 0);
                $needed = ($fullTanks ? $before->withCargo($this->tanks->cargoNeed($ships, $drives, $total)) : $before)->fly($total)->missing();

                return new StopoverSuppliesMissingException($from, $missing, $this->storageRoom->tooSmall($from, array_intersect_key($needed, $missing)));
            }
            $from = $leg->target;
        }

        return null;
    }

    /**
     * T-332: Alle machbaren Routen, die mit den wenigsten Stopps zuerst, bis `EXTRA_STOPS` darüber.
     *
     * @param list<Planet>                                      $stopovers
     * @param \Closure(Planet|SolarSystem|null, Planet|SolarSystem): FlightPlan             $leg
     * @param \Closure(FleetSupplies, Planet|SolarSystem|null, Planet|SolarSystem, int): FleetSupplies $fly
     * @param \Closure(): int                                   $bestSurplus Stopps mit weniger Bestand können ihn nicht mehr schlagen
     *
     * @return iterable<non-empty-list<FlightLeg>>
     */
    private function allRoutes(
        Planet|SolarSystem|null $origin,
        Planet|SolarSystem $target,
        array $stopovers,
        FleetSupplies $supplies,
        \Closure $leg,
        \Closure $fly,
        \Closure $bestSurplus,
    ): iterable {
        $places = [...$stopovers, $target];
        $end = count($stopovers);
        $stock = array_map(self::tankStock(...), $stopovers);
        /** @var array<string, FlightPlan|null> $flights */
        $flights = [];
        /** @var list<array{list<FlightLeg>, FleetSupplies, list<int>}> $open Etappen, Tank, Stopps */
        $open = [[[], $supplies, []]];
        $most = null;

        for ($stops = 0; $open !== [] && $stops <= ($most ?? $end); ++$stops) {
            $longer = [];
            foreach ($open as [$legs, $before, $visited]) {
                $at = $visited === [] ? -1 : $visited[count($visited) - 1];
                // Das Ziel zuerst: eine Route mit so vielen Stopps kann die Suche danach schon begrenzen.
                foreach ([$end, ...array_keys($stopovers)] as $key) {
                    $isPruned = $key !== $end && $most !== null && ($stops >= $most || $stock[$key] < $bestSurplus());
                    if ($isPruned || in_array($key, $visited, true)) {
                        continue;
                    }
                    $flight = $this->tryLeg($flights, $at . ':' . $key, $leg, $at === -1 ? $origin : $places[$at], $places[$key]);
                    if ($flight === null) {
                        continue;
                    }
                    $after = $fly($before, $at === -1 ? $origin : $places[$at], $places[$key], $flight->supplies());
                    if ($after->missing() !== []) {
                        continue;
                    }
                    $way = [...$legs, new FlightLeg($places[$key], $flight)];
                    if ($key === $end) {
                        $most ??= $stops + self::EXTRA_STOPS;
                        yield $way;
                    } else {
                        $longer[] = [$way, $after, [...$visited, $key]];
                    }
                }
            }
            $open = $longer;
        }
    }

    /**
     * @param array<string, FlightPlan|null> $flights schon berechnete Etappen, NULL: geht nicht
     * @param \Closure(Planet|SolarSystem|null, Planet|SolarSystem): FlightPlan $leg
     */
    private function tryLeg(array &$flights, string $pair, \Closure $leg, Planet|SolarSystem|null $from, Planet|SolarSystem $to): ?FlightPlan
    {
        if (!array_key_exists($pair, $flights)) {
            try {
                $flights[$pair] = $leg($from, $to);
            } catch (InterSystemTravelLockedException|JumpRangeExceededException|FlightOutOfRangeException|InsufficientShipSuppliesException) {
                $flights[$pair] = null;
            }
        }

        return $flights[$pair];
    }

    private function isFaster(FlightRoute $a, FlightRoute $b): bool
    {
        return $this->isBetter([$a->exactSeconds(), $a->legs], [$b->exactSeconds(), $b->legs]);
    }

    /**
     * Prüft und berechnet eine einzelne Etappe.
     *
     * @param iterable<Ship> $ships
     * @param int|null       $home Verbrauch vom Ziel nach Hause, NULL: wird bei Bedarf berechnet
     *
     * @return \Closure(Planet|SolarSystem|null, Planet|SolarSystem): FlightPlan
     */
    private function legPlanner(
        iterable $ships,
        Planet|SolarSystem|null $origin,
        Planet|SolarSystem $target,
        Player $owner,
        float $speed,
        Drives $drives,
        ?int &$home,
        bool $refuel = true,
    ): \Closure {
        return function (Planet|SolarSystem|null $from, Planet|SolarSystem $to) use ($ships, $origin, $target, $owner, $speed, $drives, &$home, $refuel): FlightPlan {
            $flight = $this->planner->flight($from, $to, $owner, $speed, $drives);
            $this->planner->assertInJumpRange($from, $to, $owner, $drives);
            $reserve = $to === $target ? $home ??= $this->planner->suppliesHome($target, $owner, $speed) : 0;
            $canRefuel = $refuel || $from !== $origin;
            if ($canRefuel && self::isOwn($from, $owner)) {
                $this->tanks->assertInRange($ships, $drives, $flight->supplies(), $reserve, $from === $origin);
            } else {
                $this->tanks->assertCovered($ships, $canRefuel ? $from : null, $owner, $flight->supplies(), $reserve);
            }

            return $flight;
        };
    }

    /**
     * Dijkstra über Dauer, dann Zahl der Etappen.
     *
     * @param list<Planet>                       $stopovers
     * @param \Closure(Planet|SolarSystem|null, Planet|SolarSystem): FlightPlan $leg
     *
     * @return non-empty-list<FlightLeg>|null
     */
    private function search(Planet|SolarSystem|null $origin, Planet|SolarSystem $target, array $stopovers, \Closure $leg): ?array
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
     * @param \Closure(Planet|SolarSystem|null, Planet|SolarSystem): FlightPlan             $leg
     * @param \Closure(FleetSupplies, Planet|SolarSystem|null, Planet|SolarSystem, int): FleetSupplies $fly Tanks und Fracht nach der Etappe
     *
     * @return non-empty-list<FlightLeg>|null
     */
    private function searchSupplied(Planet|SolarSystem|null $origin, Planet|SolarSystem $target, array $stopovers, FleetSupplies $supplies, \Closure $leg, \Closure $fly): ?array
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
                $flight = $this->tryLeg($flights, $at . ':' . $key, $leg, $from, $planet);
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
     * @param \Closure(FleetSupplies, Planet|SolarSystem|null, Planet|SolarSystem, int): FleetSupplies $fly
     */
    private function shortageOn(array $legs, Planet|SolarSystem|null $origin, FleetSupplies $supplies, \Closure $fly): ?StopoverSuppliesMissingException
    {
        $from = $origin;
        foreach ($legs as $leg) {
            $before = $supplies;
            $used = $leg->flight->supplies();
            $supplies = $fly($before, $from, $leg->target, $used);
            $missing = $supplies->missing();
            // Von einem Rand aus ist die erste Etappe mit der ganzen Fracht schon geprüft, dort fehlt hier nie etwas.
            if ($from instanceof Planet && $missing !== []) {
                // T-337: Was volle Tanks nicht lösen (Fracht aufgebraucht), löst auch ein Depot nicht.
                $refuelable = array_diff_key($before->fly($used)->missing(), $before->refuel(null, $used)->fly($used)->missing());

                return new StopoverSuppliesMissingException(
                    $from,
                    $missing,
                    $this->storageRoom->tooSmall($from, array_intersect_key($refuelable, $missing)),
                );
            }
            $from = $leg->target;
        }

        return null;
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
    private function stopovers(Planet|SolarSystem|null $origin, Planet|SolarSystem $target, Player $owner): array
    {
        $planets = array_filter(
            $this->planner->ownPlanets($owner),
            static fn (Planet $planet): bool => $planet !== $origin && $planet !== $target,
        );
        $stock = self::tankStock(...);
        usort($planets, static fn (Planet $a, Planet $b): int => [$stock($b), $b->isHomePlanet(), (string) $a->getId()]
            <=> [$stock($a), $a->isHomePlanet(), (string) $b->getId()]);

        return $planets;
    }

    /** Der knappste Tankvorrat. */
    private static function tankStock(Planet $planet): int
    {
        return min(array_map($planet->getResourceAmount(...), Ship::TANK_RESOURCES));
    }

    /** @param non-empty-list<FlightLeg> $legs */
    private function wayBack(array $legs, Planet|SolarSystem|null $origin, Player $owner, float $speed, Drives $drives): int
    {
        $lastPort = count($legs) === 1 ? $origin : $legs[count($legs) - 2]->target;

        return self::isOwn($lastPort, $owner)
            ? $this->planner->flight($legs[count($legs) - 1]->target, $lastPort, $owner, $speed, $drives)->supplies()
            : 0;
    }

    private static function isOwn(Planet|SolarSystem|null $place, Player $player): bool
    {
        return $place instanceof Planet && $place->isOwnedBy($player);
    }
}
