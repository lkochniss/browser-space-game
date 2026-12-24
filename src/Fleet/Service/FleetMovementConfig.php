<?php

declare(strict_types=1);

namespace App\Fleet\Service;

/**
 * Reisezeiten: Grundzeit nach Entfernung, geteilt durch das Tempo.
 *
 * - gleiches System (0 Schritte): 30 min
 * - anderes System: 6 h je Schritt (T-293), siehe `SolarSystem::stepsTo()`
 *
 * Das langsamste Schiff der Flotte bestimmt, mal Faktor des Antriebs (T-295): TRANSPORT_LARGE (Tempo 0.6) braucht im System
 * 30 min / 0.6 = 50 min.
 */
class FleetMovementConfig
{
    public const INTRA_SYSTEM_BASE_SECONDS = 1800;   // 30min
    public const SECONDS_PER_STEP = 21600;           // 6h

    /** @param int $steps Schritte zwischen den Systemen, 0 im selben System */
    public function getBaseDurationSeconds(int $steps): int
    {
        return $steps === 0 ? self::INTRA_SYSTEM_BASE_SECONDS : $steps * self::SECONDS_PER_STEP;
    }

    /**
     * Effective Travel-Duration in Sekunden.
     * fleetMinSpeed = min(getSpeed) aller Schiffe in der Fleet × Antrieb.
     */
    public function computeDurationSeconds(int $steps, float $fleetMinSpeed): int
    {
        return (int) round($this->computeExactSeconds($steps, $fleetMinSpeed));
    }

    /** T-307: Ohne Rundung, zum Vergleich von Routen. */
    public function computeExactSeconds(int $steps, float $fleetMinSpeed): float
    {
        if ($fleetMinSpeed <= 0.0) {
            $fleetMinSpeed = 1.0;
        }

        return max(60.0, $this->getBaseDurationSeconds($steps) / $fleetMinSpeed);
    }
}
