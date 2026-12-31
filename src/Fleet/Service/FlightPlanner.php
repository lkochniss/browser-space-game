<?php

declare(strict_types=1);

namespace App\Fleet\Service;

use App\Fleet\Exception\InterSystemTravelLockedException;
use App\Fleet\Exception\JumpRangeExceededException;
use App\Fleet\ValueObject\Drive;
use App\Fleet\ValueObject\Drives;
use App\Fleet\ValueObject\FlightLeg;
use App\Fleet\ValueObject\FlightPlan;
use App\Fleet\ValueObject\FlightSegment;
use App\Fleet\ValueObject\FlightSegmentKind;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\Research\Repository\PlayerResearchRepository;
use App\Ship\Model\Ship;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\Repository\SolarSystemRepository;

/**
 * Dauer, Verbrauch und Sprungweite eines Flugs und der Weg zum nächsten eigenen Planeten (T-287, T-295).
 *
 * T-333: In ein anderes System geht es vom Planeten zum Rand (Systemantrieb), in Sprüngen von Rand zu Rand (Sternenantrieb) und
 * vom Rand zum Planeten (Systemantrieb).
 */
readonly class FlightPlanner
{
    /** T-017b: Wormhole-Travel ist 5× schneller als normale Inter-System-Reise. */
    public const WORMHOLE_SPEED_FACTOR = 0.2;

    public function __construct(
        private FleetMovementConfig $movementConfig,
        private PlayerResearchRepository $playerResearchRepository,
        private WormholeRouteDetector $wormholeRouteDetector,
        private DriveService $drives,
        private SolarSystemRepository $systems,
    ) {
    }

    /**
     * T-333: Ein System als Start oder Ziel steht für seinen Rand. Liegt das Ziel außer Sprungweite, rechnet der Plan mit einem
     * einzigen Sprung, ablehnen muss es `assertInJumpRange()`.
     *
     * @param float       $speed  Tempo des (langsamsten) Schiffs ohne Antrieb
     * @param Drives|null $drives schon geladene Antriebe des Spielers
     *
     * @throws InterSystemTravelLockedException
     */
    public function flight(Planet|SolarSystem|null $origin, Planet|SolarSystem $target, Player $player, float $speed, ?Drives $drives = null): FlightPlan
    {
        return $this->flightWith($drives ?? $this->drives->drivesOf($player), $origin, $target, $player, $speed);
    }

    /**
     * T-333: Die Weite gilt je Sprung, dazwischen liegt der Rand eines Systems. Der Rückweg zu einem eigenen Planeten ist nie
     * zu weit, sonst säße ein Schiff fest.
     *
     * @throws InterSystemTravelLockedException
     * @throws JumpRangeExceededException
     */
    public function assertInJumpRange(
        Planet|SolarSystem|null $origin,
        Planet|SolarSystem $target,
        Player $player,
        ?Drives $drives = null,
    ): void {
        $steps = $this->stepsBetween($origin, $target);
        if ($steps === 0) {
            return;
        }
        $drive = ($drives ?? $this->drives->drivesOf($player))->interstellar ?? throw new InterSystemTravelLockedException();
        $isWayBack = !self::isOwn($origin, $player) && self::isOwn($target, $player);

        if (!$isWayBack && $this->jumps(self::systemOf($origin), self::systemOf($target), $drive->type->getMaxSystemRange()) === null) {
            throw new JumpRangeExceededException($steps, $drive->type);
        }
    }

    /**
     * T-287: Verbrauch bis zum nächsten eigenen Planeten, 0 auf einem eigenen. Nur dort lässt sich tanken.
     *
     * @throws InterSystemTravelLockedException wenn ohne FTL keiner erreichbar ist
     */
    public function suppliesHome(Planet|SolarSystem $from, Player $player, float $speed): int
    {
        if (self::isOwn($from, $player)) {
            return 0;
        }

        $drives = $this->drives->drivesOf($player);
        $least = null;
        foreach ($this->ownPlanets($player) as $planet) {
            try {
                $supplies = $this->flightWith($drives, $from, $planet, $player, $speed)->supplies();
            } catch (InterSystemTravelLockedException) {
                continue;
            }
            $least = min($least ?? $supplies, $supplies);
        }

        return $least ?? throw new InterSystemTravelLockedException();
    }

    /** T-307: Der schnellste Weg zu einem anderen eigenen Planeten, NULL wenn keiner erreichbar ist. */
    public function nearestOwnPlanet(Planet|SolarSystem $from, Player $player, float $speed): ?FlightLeg
    {
        $drives = $this->drives->drivesOf($player);
        $nearest = null;
        foreach ($this->ownPlanets($player) as $planet) {
            if ($planet === $from) {
                continue;
            }
            try {
                $flight = $this->flightWith($drives, $from, $planet, $player, $speed);
            } catch (InterSystemTravelLockedException) {
                continue;
            }
            if ($nearest === null || $flight->seconds < $nearest->flight->seconds) {
                $nearest = new FlightLeg($planet, $flight);
            }
        }

        return $nearest;
    }

    /**
     * T-287: Was ein liegendes Schiff für den Heimweg im Tank behalten muss. In einer Flotte zählt
     * das langsamste Schiff.
     *
     * @throws InterSystemTravelLockedException
     */
    public function reserveOf(Ship $ship): int
    {
        $place = $ship->getPlanet() ?? ($ship->getFleet()?->isAtRim() === true ? $ship->getFleet()->getOrigin() : null);
        $owner = $ship->getOwner();
        if ($place === null || $owner === null) {
            return 0;
        }

        return $this->suppliesHome($place, $owner, $ship->getFleet()?->getMinSpeed() ?? $ship->getType()->getSpeed());
    }

    private function flightWith(Drives $drives, Planet|SolarSystem|null $origin, Planet|SolarSystem $target, Player $player, float $speed): FlightPlan
    {
        $steps = $this->stepsBetween($origin, $target);
        if ($steps === 0 && $origin instanceof Planet && $target instanceof Planet) {
            return new FlightPlan([$this->segment(
                FlightSegmentKind::IN_SYSTEM,
                $target,
                $this->movementConfig->getBaseSupplies(0),
                $drives->system,
                $speed,
                $drives->flightTimePercent,
            )], $drives->flightTimePercent);
        }

        $segments = [];
        if ($origin instanceof Planet) {
            $segments[] = $this->segment(FlightSegmentKind::TO_RIM, $origin->getSolarSystem(), $this->movementConfig->getRimSupplies($origin), $drives->system, $speed, $drives->flightTimePercent);
        }
        if ($steps > 0) {
            // T-026: Inter-System-Travel braucht FTL (ftl_hyperdrive L1+)
            $drive = $drives->interstellar ?? throw new InterSystemTravelLockedException();
            $from = self::systemOf($origin);
            $to = self::systemOf($target);
            foreach ($this->jumps($from, $to, $drive->type->getMaxSystemRange()) ?? [[$to, $steps]] as [$system, $jumpSteps]) {
                $factor = $this->hasWormhole($from, $system, $player) ? self::WORMHOLE_SPEED_FACTOR : 1.0;
                $segments[] = $this->segment(FlightSegmentKind::JUMP, $system, $this->movementConfig->getBaseSupplies($jumpSteps), $drive, $speed, $drives->flightTimePercent, $factor);
                $from = $system;
            }
        }
        if ($target instanceof Planet) {
            $segments[] = $this->segment(FlightSegmentKind::TO_PLANET, $target, $this->movementConfig->getRimSupplies($target), $drives->system, $speed, $drives->flightTimePercent);
        }

        return new FlightPlan($segments, $drives->flightTimePercent);
    }

    private function segment(
        FlightSegmentKind $kind,
        Planet|SolarSystem|null $to,
        int $baseSupplies,
        Drive $drive,
        float $speed,
        int $timePercent,
        float $factor = 1.0,
    ): FlightSegment {
        $exact = $this->movementConfig->exactSeconds($baseSupplies, $speed * $drive->getSpeedMultiplier()) * $factor;

        return new FlightSegment(
            $kind,
            $to,
            FlightPlan::wholeSeconds($exact, $timePercent),
            $this->movementConfig->exactSupplies($baseSupplies, $speed * $drive->type->getSpeedMultiplier()) * $factor,
            $drive->getConsumptionPermille(),
            $exact,
        );
    }

    /** T-017b: Wurmloch zwischen den Systemen, und der Spieler hat die Forschung dafür (z. B. ftl_warp). */
    private function hasWormhole(?SolarSystem $from, ?SolarSystem $to, Player $player): bool
    {
        $wormhole = $from === null || $to === null ? null : $this->wormholeRouteDetector->findRoute($from, $to);
        $slug = $wormhole?->getRequiredTechSlug();

        return $wormhole !== null && ($slug === null || $this->hasResearch($player, $slug));
    }

    /**
     * T-333: Sprünge von Rand zu Rand, jeder in Sprungweite: wenigste Schritte, dann wenigste Sprünge. In Reichweite ist es immer
     * einer.
     *
     * @return non-empty-list<array{SolarSystem|null, int}>|null System und Schritte je Sprung, NULL ohne Weg
     */
    private function jumps(?SolarSystem $from, ?SolarSystem $to, int $range): ?array
    {
        $steps = $from === null || $to === null ? 1 : $from->stepsTo($to);
        if ($steps <= $range) {
            return [[$to, $steps]];
        }

        // Ohne Position gelten Systeme als 1 Schritt entfernt, darüber ließe sich abkürzen.
        $open = array_filter(
            $this->systems->findAll(),
            static fn (SolarSystem $system): bool => $system !== $from && $system->getPositionX() !== null && $system->getPositionY() !== null,
        );
        /** @var array<int, array{int, list<array{SolarSystem, int}>}> $best Schritte und Sprünge bis zu jedem offenen System */
        $best = [];
        [$done, $way] = [0, []];
        while ($from !== $to) {
            foreach ($open as $key => $system) {
                $jump = $from->stepsTo($system);
                $candidate = [$done + $jump, [...$way, [$system, $jump]]];
                if ($jump <= $range && (!isset($best[$key]) || self::isShorter($candidate, $best[$key]))) {
                    $best[$key] = $candidate;
                }
            }
            $next = null;
            foreach ($best as $key => $candidate) {
                if ($next === null || self::isShorter($candidate, $best[$next])) {
                    $next = $key;
                }
            }
            if ($next === null) {
                return null;
            }
            [$done, $way] = $best[$next];
            $from = $open[$next];
            unset($open[$next], $best[$next]);
        }

        return $way;
    }

    /**
     * @param array{int, list<array{SolarSystem, int}>} $a
     * @param array{int, list<array{SolarSystem, int}>} $b
     */
    private static function isShorter(array $a, array $b): bool
    {
        return [$a[0], count($a[1])] < [$b[0], count($b[1])];
    }

    /** @return list<Planet> */
    public function ownPlanets(Player $player): array
    {
        // Eine verlorene Kolonie kann noch in der geladenen Liste stehen.
        return array_values(array_filter(
            $player->getPlanets()->toArray(),
            static fn (Planet $planet): bool => $planet->isOwnedBy($player),
        ));
    }

    private function hasResearch(Player $player, string $slug): bool
    {
        return ($this->playerResearchRepository->findOneByPlayerAndSlug($player, $slug)?->getLevel() ?? 0) >= 1;
    }

    /** T-293: 0 im selben System. Ohne System gilt ein Planet als 1 Schritt entfernt. */
    private function stepsBetween(Planet|SolarSystem|null $origin, Planet|SolarSystem $target): int
    {
        $originSystem = self::systemOf($origin);
        $targetSystem = self::systemOf($target);

        return $originSystem === null || $targetSystem === null ? 1 : $originSystem->stepsTo($targetSystem);
    }

    private static function systemOf(Planet|SolarSystem|null $place): ?SolarSystem
    {
        return $place instanceof Planet ? $place->getSolarSystem() : $place;
    }

    /** Der Rand eines Systems gehört niemandem. */
    private static function isOwn(Planet|SolarSystem|null $place, Player $player): bool
    {
        return $place instanceof Planet && $place->isOwnedBy($player);
    }
}
