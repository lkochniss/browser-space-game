<?php

declare(strict_types=1);

namespace App\SolarSystem\Service;

use App\SolarSystem\Model\SolarSystem;

/**
 * T-333: Verteilt die Planeten eines Systems auf Umlaufbahnen, 1 ist die innerste. Wer eine hat, behält sie.
 */
readonly class PlanetOrbitService
{
    public const ORBITS = 7;

    /** Für alle Spieler gleich, der Start soll nicht vom Zufall abhängen. */
    public const HOME_ORBIT = 5;

    /** @return bool ob etwas geändert wurde */
    public function distribute(SolarSystem $system): bool
    {
        $missing = [];
        $changed = false;
        $free = array_combine(range(1, self::ORBITS), range(1, self::ORBITS));
        foreach ($system->getPlanets() as $planet) {
            if ($planet->isHomePlanet() && $planet->getOrbit() === null) {
                $planet->setOrbit(self::HOME_ORBIT);
                $changed = true;
            } elseif ($planet->getOrbit() === null) {
                $missing[] = $planet;
            }
            unset($free[$planet->getOrbit() ?? 0]);
        }
        foreach ($missing as $planet) {
            // Mehr Planeten als Bahnen: dann teilen sich welche eine.
            $orbit = $free === [] ? random_int(1, self::ORBITS) : array_rand($free);
            unset($free[$orbit]);
            $planet->setOrbit($orbit);
        }

        return $changed || $missing !== [];
    }
}
