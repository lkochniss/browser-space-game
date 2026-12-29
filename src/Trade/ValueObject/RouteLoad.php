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
     * @param array<string, int>              $supplies T-358: ResourceType-Wert => Vorrat für die Flüge im Laderaum, zählt nicht zur Ware
     * @param float                           $foreign  T-358: m³, die Fracht belegt, die weder Ware noch Vorrat ist, samt `$stuck`
     * @param bool                            $suppliesFit T-358: Neben der Fracht, die an Bord bleibt, ist Platz für diesen Vorrat
     */
    public function __construct(
        public array $amounts,
        public array $blockers,
        public float $volume,
        public float $minimum,
        public float $hold,
        public array $stuck = [],
        public array $supplies = [],
        public float $foreign = 0.0,
        public bool $suppliesFit = true,
    ) {
    }

    /** @param bool $isDailyTripDue T-353: Einmal am Tag genügt, was da ist */
    public function isWorthTheTrip(bool $isDailyTripDue): bool
    {
        // Volumen sind Summen von Kommazahlen: der Rest darf die Grenze nicht verschieben.
        return $this->amounts !== [] && ($isDailyTripDue || $this->volume >= $this->minimum - 1e-6);
    }
}
