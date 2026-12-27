<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

/**
 * T-315: Vorschau eines Flugs vor dem Start.
 */
final readonly class FlightPreview
{
    /**
     * @param int          $supplies Verbrauch je Schiff und je Wasser, Nahrung und Sauerstoff
     * @param list<StopView> $stops  Zwischenstopps in Flugrichtung
     * @param array<string, int> $cargoUse T-328: was für alle Schiffe aus der Fracht der Transporter kommt, Name => Menge
     * @param array<string, int> $cargoHome T-328: was davon für den Rückweg an Bord bleiben muss, Name => Menge
     * @param list<FlightSegmentView> $segments T-333: Abschnitte aller Etappen in Flugrichtung
     * @param list<string> $names T-332: wofür die Route die beste ist, z. B. "Schnellste"
     * @param list<string> $stopIds T-332: Planeten-IDs der Stopps, damit wählt das Formular die Route
     */
    public function __construct(
        public string $durationLabel,
        public int $ticks,
        public int $supplies,
        public array $stops,
        public array $cargoUse = [],
        public array $cargoHome = [],
        public array $segments = [],
        public array $names = [],
        public array $stopIds = [],
    ) {
    }
}
