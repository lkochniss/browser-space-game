<?php

declare(strict_types=1);

namespace App\Fleet\Service;

use App\Fleet\Exception\InterSystemTravelLockedException;
use App\Fleet\Exception\JumpRangeExceededException;
use App\Fleet\ValueObject\Drives;
use App\Fleet\ValueObject\FlightLeg;
use App\Fleet\ValueObject\FlightPlan;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\Research\Repository\PlayerResearchRepository;
use App\Ship\Model\Ship;

/**
 * Dauer, Verbrauch und Sprungweite eines Flugs und der Weg zum nächsten eigenen Planeten (T-287, T-295).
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
    ) {
    }

    /**
     * @param float       $speed  Tempo des (langsamsten) Schiffs ohne Antrieb
     * @param Drives|null $drives schon geladene Antriebe des Spielers
     *
     * @throws InterSystemTravelLockedException
     */
    public function flight(?Planet $origin, Planet $target, Player $player, float $speed, ?Drives $drives = null): FlightPlan
    {
        return $this->flightWith($drives ?? $this->drives->drivesOf($player), $origin, $target, $player, $speed);
    }

    /**
     * T-295: Gemessen wird ab dem letzten eigenen Planeten. Fehlt er (Spielstände von vorher), zählt der
     * nächste. Der Rückweg zu einem eigenen Planeten ist nie zu weit, sonst säße ein Schiff fest.
     *
     * @throws InterSystemTravelLockedException
     * @throws JumpRangeExceededException
     */
    public function assertInJumpRange(
        ?Planet $origin,
        Planet $target,
        Player $player,
        ?Planet $lastOwnPlanet = null,
        ?Drives $drives = null,
    ): void {
        if ($this->stepsBetween($origin, $target) === 0) {
            return;
        }
        $drive = ($drives ?? $this->drives->drivesOf($player))->interstellar ?? throw new InterSystemTravelLockedException();

        if ($origin?->isOwnedBy($player) === true) {
            $steps = $this->stepsBetween($origin, $target);
        } elseif ($target->isOwnedBy($player)) {
            return;
        } elseif ($lastOwnPlanet !== null) {
            $steps = $this->stepsBetween($lastOwnPlanet, $target);
        } else {
            $distances = array_map(
                fn (Planet $planet): int => $this->stepsBetween($planet, $target),
                $this->ownPlanets($player),
            );
            $steps = $distances === [] ? $this->stepsBetween($origin, $target) : min($distances);
        }

        if ($steps > $drive->type->getMaxSystemRange()) {
            throw new JumpRangeExceededException($steps, $drive->type);
        }
    }

    /**
     * T-287: Verbrauch bis zum nächsten eigenen Planeten, 0 auf einem eigenen. Nur dort lässt sich tanken.
     *
     * @throws InterSystemTravelLockedException wenn ohne FTL keiner erreichbar ist
     */
    public function suppliesHome(Planet $from, Player $player, float $speed): int
    {
        if ($from->isOwnedBy($player)) {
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

    /** T-307: Der schnellste Weg zu einem eigenen Planeten, NULL wenn keiner erreichbar ist. */
    public function nearestOwnPlanet(Planet $from, Player $player, float $speed): ?FlightLeg
    {
        $drives = $this->drives->drivesOf($player);
        $nearest = null;
        foreach ($this->ownPlanets($player) as $planet) {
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
        $planet = $ship->getPlanet();
        $owner = $ship->getOwner();
        if ($planet === null || $owner === null) {
            return 0;
        }

        return $this->suppliesHome($planet, $owner, $ship->getFleet()?->getMinSpeed() ?? $ship->getType()->getSpeed());
    }

    private function flightWith(Drives $drives, ?Planet $origin, Planet $target, Player $player, float $speed): FlightPlan
    {
        $steps = $this->stepsBetween($origin, $target);
        // T-026: Inter-System-Travel braucht FTL (ftl_hyperdrive L1+)
        $drive = $steps === 0 ? $drives->system : $drives->interstellar ?? throw new InterSystemTravelLockedException();
        $duration = $this->movementConfig->computeDurationSeconds($steps, $speed * $drive->getSpeedMultiplier());
        $exact = $this->movementConfig->computeExactSeconds($steps, $speed * $drive->getSpeedMultiplier());
        $withoutEfficiency = $this->movementConfig->computeDurationSeconds($steps, $speed * $drive->type->getSpeedMultiplier());

        // T-017b: Wormhole-Speed-Bonus wenn Pair zwischen Origin/Target-System
        // existiert + Player hat Wormhole-Tech (z.B. ftl_warp).
        $originSystem = $origin?->getSolarSystem();
        $targetSystem = $target->getSolarSystem();
        if ($steps > 0 && $originSystem !== null && $targetSystem !== null) {
            $wormhole = $this->wormholeRouteDetector->findRoute($originSystem, $targetSystem);
            $requiredSlug = $wormhole?->getRequiredTechSlug();
            if ($wormhole !== null && ($requiredSlug === null || $this->hasResearch($player, $requiredSlug))) {
                $duration = (int) max(1, round($duration * self::WORMHOLE_SPEED_FACTOR));
                $exact *= self::WORMHOLE_SPEED_FACTOR;
                $withoutEfficiency = (int) max(1, round($withoutEfficiency * self::WORMHOLE_SPEED_FACTOR));
            }
        }

        return new FlightPlan($duration, $withoutEfficiency, $drive->getConsumptionPermille(), $exact);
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
    private function stepsBetween(?Planet $origin, Planet $target): int
    {
        $originSystem = $origin?->getSolarSystem();
        $targetSystem = $target->getSolarSystem();

        return $originSystem === null || $targetSystem === null ? 1 : $originSystem->stepsTo($targetSystem);
    }
}
