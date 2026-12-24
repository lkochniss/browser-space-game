<?php

declare(strict_types=1);

namespace App\Fleet\Service;

use App\Fleet\Exception\InterSystemTravelLockedException;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\Research\Repository\PlayerResearchRepository;
use App\Ship\Model\Ship;
use App\Tick\ValueObject\TickLength;

/**
 * Flugdauer zwischen zwei Planeten und der Weg zum nächsten eigenen Planeten (T-287).
 */
readonly class FlightPlanner
{
    /** T-017b: Wormhole-Travel ist 5× schneller als normale Inter-System-Reise. */
    public const WORMHOLE_SPEED_FACTOR = 0.2;

    public function __construct(
        private FleetMovementConfig $movementConfig,
        private PlayerResearchRepository $playerResearchRepository,
        private WormholeRouteDetector $wormholeRouteDetector,
    ) {
    }

    /**
     * @throws InterSystemTravelLockedException
     */
    public function durationSeconds(?Planet $origin, Planet $target, Player $player, float $speed): int
    {
        $sameSystem = $this->isSameSystem($origin, $target);
        // T-026: Inter-System-Travel braucht FTL (ftl_hyperdrive L1+)
        if (!$sameSystem && !$this->hasResearch($player, 'ftl_hyperdrive')) {
            throw new InterSystemTravelLockedException();
        }
        $duration = $this->movementConfig->computeDurationSeconds($sameSystem, $speed);

        // T-017b: Wormhole-Speed-Bonus wenn Pair zwischen Origin/Target-System
        // existiert + Player hat Wormhole-Tech (z.B. ftl_warp).
        $originSystem = $origin?->getSolarSystem();
        $targetSystem = $target->getSolarSystem();
        if (!$sameSystem && $originSystem !== null && $targetSystem !== null) {
            $wormhole = $this->wormholeRouteDetector->findRoute($originSystem, $targetSystem);
            $requiredSlug = $wormhole?->getRequiredTechSlug();
            if ($wormhole !== null && ($requiredSlug === null || $this->hasResearch($player, $requiredSlug))) {
                $duration = (int) max(1, round($duration * self::WORMHOLE_SPEED_FACTOR));
            }
        }

        return $duration;
    }

    /**
     * T-287: Ticks zum nächsten eigenen Planeten, 0 auf einem eigenen. Nur dort lässt sich tanken.
     *
     * @throws InterSystemTravelLockedException wenn ohne FTL keiner erreichbar ist
     */
    public function ticksHome(Planet $from, Player $player, float $speed): int
    {
        if ($from->isOwnedBy($player)) {
            return 0;
        }

        $shortest = null;
        foreach ($player->getPlanets() as $planet) {
            // Eine verlorene Kolonie kann noch in der geladenen Liste stehen.
            if (!$planet->isOwnedBy($player)) {
                continue;
            }
            try {
                $ticks = TickLength::ticksFor($this->durationSeconds($from, $planet, $player, $speed));
            } catch (InterSystemTravelLockedException) {
                continue;
            }
            $shortest = min($shortest ?? $ticks, $ticks);
        }

        return $shortest ?? throw new InterSystemTravelLockedException();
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

        return $this->ticksHome($planet, $owner, $ship->getFleet()?->getMinSpeed() ?? $ship->getEffectiveSpeed());
    }

    private function hasResearch(Player $player, string $slug): bool
    {
        return ($this->playerResearchRepository->findOneByPlayerAndSlug($player, $slug)?->getLevel() ?? 0) >= 1;
    }

    private function isSameSystem(?Planet $origin, Planet $target): bool
    {
        $originSystem = $origin?->getSolarSystem();
        $targetSystem = $target->getSolarSystem();
        if ($originSystem === null || $targetSystem === null) {
            // Falls SolarSystem nicht gesetzt: defaultiere zu inter-system (konservativ).
            return false;
        }

        return $originSystem->getId()->equals($targetSystem->getId());
    }
}
