<?php

declare(strict_types=1);

namespace App\Fleet\Service;

use App\Planet\Model\Planet;
use App\SolarSystem\Service\PlanetOrbitService;
use App\Tick\ValueObject\TickLength;

/**
 * Reisezeiten: Grundzeit nach Entfernung, geteilt durch das Tempo.
 *
 * - gleiches System (0 Schritte): 30 min
 * - Sprung in ein anderes System: 6 h je Schritt (T-293), siehe `SolarSystem::stepsTo()`
 * - T-333: zwischen Planet und Rand seines Systems: 4 bis 16 Ticks, außen kurz, innen lang
 *
 * Das langsamste Schiff der Flotte bestimmt, mal Faktor des Antriebs (T-295): TRANSPORT_LARGE (Tempo 0.6) braucht im System
 * 30 min / 0.6 = 50 min.
 */
class FleetMovementConfig
{
    public const INTRA_SYSTEM_BASE_SECONDS = 1800;   // 30min
    public const SECONDS_PER_STEP = 21600;           // 6h

    /** T-333: Ticks von der äußersten Umlaufbahn zum Rand, jede Bahn weiter innen kostet RIM_TICKS_PER_ORBIT mehr. */
    private const RIM_TICKS_OUTERMOST = 4;
    private const RIM_TICKS_PER_ORBIT = 2;
    private const MIDDLE_ORBIT = 4;

    /** @param int $steps Schritte zwischen den Systemen, 0 im selben System */
    public function getBaseDurationSeconds(int $steps): int
    {
        return $steps === 0 ? self::INTRA_SYSTEM_BASE_SECONDS : $steps * self::SECONDS_PER_STEP;
    }

    /** T-333: Grundzeit zwischen dem Planeten und dem Rand seines Systems, in beide Richtungen gleich. */
    public function getRimSeconds(Planet $planet): int
    {
        $orbit = min(PlanetOrbitService::ORBITS, max(1, $planet->getOrbit() ?? self::MIDDLE_ORBIT));

        return TickLength::SECONDS * (self::RIM_TICKS_OUTERMOST + self::RIM_TICKS_PER_ORBIT * (PlanetOrbitService::ORBITS - $orbit));
    }

    /** Dauer ohne Rundung, zum Vergleich von Routen (T-307). Tempo = langsamstes Schiff × Antrieb. */
    public function exactSeconds(int $baseSeconds, float $fleetMinSpeed): float
    {
        if ($fleetMinSpeed <= 0.0) {
            $fleetMinSpeed = 1.0;
        }

        return max(60.0, $baseSeconds / $fleetMinSpeed);
    }
}
