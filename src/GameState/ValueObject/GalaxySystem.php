<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

use App\SolarSystem\ValueObject\ClusterKind;

/**
 * T-316: Ein entdecktes Sonnensystem auf der Galaxieseite.
 */
final readonly class GalaxySystem
{
    /**
     * @param string|null        $distance Entfernung vom Heimatsystem, NULL ohne Heimatsystem
     * @param list<GalaxyPlanet> $planets  leer, solange das System nicht erkundet ist
     * @param bool               $explored T-363: FALSE: nur entdeckt, die Planeten sind unbekannt
     * @param ProbeStatus|null   $probe    eigene Sonde auf dem Weg dorthin
     * @param array<string, string> $launchChoices fertige Sonden für dieses System, ID => Name und Flugzeit
     * @param list<SalvageField> $fields    T-204: bergbare Felder mit Inhalt, leer, solange das System nicht erkundet ist
     * @param list<NestStatus> $nests        T-074: Piratennester, leer, solange das System nicht erkundet ist
     */
    public function __construct(
        public string $id,
        public string $name,
        public ?string $distance,
        public array $planets,
        public bool $explored = true,
        public ?ProbeStatus $probe = null,
        public array $launchChoices = [],
        public ClusterKind $cluster = ClusterKind::START,
        public array $fields = [],
        public array $nests = [],
    ) {
    }
}
