<?php

declare(strict_types=1);

namespace App\Planet\ValueObject;

use App\Fleet\ValueObject\FlightSegment;
use App\Planet\Model\Planet;
use DomainException;

/**
 * T-294: Was ein Kolonieflug vor dem Start zeigt.
 */
final readonly class ColonyFlightPreview
{
    /**
     * @param int|null    $durationSeconds NULL, wenn es ohne Forschung keinen Weg gibt
     * @param int|null    $supplies        Verbrauch aus dem Tank je Wasser, Nahrung und Sauerstoff
     * @param string|null $blocker         warum der Flug nicht starten kann, NULL wenn er kann
     * @param list<Planet> $stops          T-307: eigene Planeten, die das Schiff unterwegs anfliegt
     * @param array<string, int> $provisions T-316: Vorräte und Baumaterial für die Kolonie, ResourceType-Wert => Menge an Bord beim Start
     * @param DomainException|null $cause T-324: der Grund aus $blocker mit seinen Daten
     * @param array<string, int> $cargoUse T-328: was davon aus der Fracht der Begleiter kommt, ResourceType-Wert => Menge
     * @param list<FlightSegment> $segments T-333: Abschnitte aller Etappen
     */
    public function __construct(
        public ?int $durationSeconds,
        public ?int $ticks,
        public ?int $supplies,
        public ?string $blocker,
        public array $stops = [],
        public array $provisions = [],
        public ?DomainException $cause = null,
        public array $cargoUse = [],
        public array $segments = [],
    ) {
    }
}
