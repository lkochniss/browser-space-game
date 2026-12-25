<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

/**
 * T-316: Ein entdecktes Sonnensystem auf der Galaxieseite.
 */
final readonly class GalaxySystem
{
    /**
     * @param string|null        $distance Entfernung vom Heimatsystem, NULL ohne Heimatsystem
     * @param list<GalaxyPlanet> $planets
     */
    public function __construct(
        public string $id,
        public string $name,
        public ?string $distance,
        public array $planets,
    ) {
    }
}
