<?php

declare(strict_types=1);

namespace App\Fleet\Service;

use App\Planet\Model\Planet;
use App\SolarSystem\Service\PlanetOrbitService;

/**
 * Länge und Dauer von Flügen. Die Länge steht als Vorrat da: so viel Wasser, Nahrung und Sauerstoff verbraucht ein Schiff mit
 * Tempo 1 ohne Forschung. Die Dauer folgt daraus mit SECONDS_PER_SUPPLY (T-333).
 *
 * - gleiches System (0 Schritte): 2 (4 min)
 * - Sprung in ein anderes System: 24 je Schritt (48 min), siehe `SolarSystem::stepsTo()`
 * - T-333: zwischen Planet und Rand seines Systems: 4 bis 16 (8 bis 32 min), außen kurz, innen lang
 *
 * Das langsamste Schiff der Flotte bestimmt, mal Faktor des Antriebs (T-295): TRANSPORT_LARGE (Tempo 0.6) braucht im System
 * 4 min / 0.6 = 6 min 40 s.
 */
class FleetMovementConfig
{
    /**
     * T-333: Flugzeit je Einheit Vorrat. Kleiner macht alle Flüge schneller, ohne Reichweite und Tanks zu ändern. Mit 120 braucht das
     * Kolonieschiff ins Nachbarsystem (Heimat auf Bahn 5, Ziel auf Bahn 4) 2 Stunden.
     */
    public const SECONDS_PER_SUPPLY = 120;

    public const IN_SYSTEM_SUPPLIES = 2;
    public const SUPPLIES_PER_STEP = 24;

    /** T-333: Von der äußersten Umlaufbahn zum Rand, jede Bahn weiter innen kostet RIM_SUPPLIES_PER_ORBIT mehr. */
    private const RIM_SUPPLIES_OUTERMOST = 4;
    private const RIM_SUPPLIES_PER_ORBIT = 2;
    private const MIDDLE_ORBIT = 4;

    /** @param int $steps Schritte zwischen den Systemen, 0 im selben System */
    public function getBaseSupplies(int $steps): int
    {
        return $steps === 0 ? self::IN_SYSTEM_SUPPLIES : $steps * self::SUPPLIES_PER_STEP;
    }

    /** T-333: Zwischen dem Planeten und dem Rand seines Systems, in beide Richtungen gleich. */
    public function getRimSupplies(Planet $planet): int
    {
        $orbit = min(PlanetOrbitService::ORBITS, max(1, $planet->getOrbit() ?? self::MIDDLE_ORBIT));

        return self::RIM_SUPPLIES_OUTERMOST + self::RIM_SUPPLIES_PER_ORBIT * (PlanetOrbitService::ORBITS - $orbit);
    }

    /** Vorrat bei diesem Tempo, ohne Rundung. */
    public function exactSupplies(int $baseSupplies, float $fleetMinSpeed): float
    {
        return $baseSupplies / ($fleetMinSpeed > 0.0 ? $fleetMinSpeed : 1.0);
    }

    /** Dauer ohne Rundung, zum Vergleich von Routen (T-307). Tempo = langsamstes Schiff × Antrieb. */
    public function exactSeconds(int $baseSupplies, float $fleetMinSpeed): float
    {
        return max(60.0, $this->exactSupplies($baseSupplies, $fleetMinSpeed) * self::SECONDS_PER_SUPPLY);
    }
}
