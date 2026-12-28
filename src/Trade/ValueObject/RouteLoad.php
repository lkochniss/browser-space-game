<?php

declare(strict_types=1);

namespace App\Trade\ValueObject;

/** T-341: Was eine Route in einer Richtung jetzt an Bord hätte (schon Geladenes zählt mit), und ob sich die Fahrt lohnt. */
final readonly class RouteLoad
{
    /**
     * @param array<string, int>              $amounts  ResourceType-Wert => Menge an Bord beim Abflug, nur was größer als 0 ist
     * @param array<string, RouteGoodBlocker> $blockers ResourceType-Wert => Grund, für Waren ohne Menge
     * @param float                           $volume   m³ dieser Mengen
     * @param float                           $minimum  m³, ab denen die Route sofort startet
     * @param float                           $hold     m³ Laderaum, die diese Richtung nutzen kann
     * @param array<string, int>              $stuck    ResourceType-Wert => Menge an Bord, die nicht gebraucht wird und nicht von Bord kann
     */
    public function __construct(
        public array $amounts,
        public array $blockers,
        public float $volume,
        public float $minimum,
        public float $hold,
        public array $stuck = [],
    ) {
    }

    /** @param bool $isDailyTripDue T-353: Einmal am Tag genügt, was da ist */
    public function isWorthTheTrip(bool $isDailyTripDue): bool
    {
        // Volumen sind Summen von Kommazahlen: der Rest darf die Grenze nicht verschieben.
        return $this->amounts !== [] && ($isDailyTripDue || $this->volume >= $this->minimum - 1e-6);
    }
}
