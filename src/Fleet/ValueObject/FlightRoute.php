<?php

declare(strict_types=1);

namespace App\Fleet\ValueObject;

use App\Planet\Model\Planet;
use App\SolarSystem\Model\SolarSystem;

/**
 * T-307: Weg zum Ziel, direkt oder über eigene Planeten. Wartezeiten an Zwischenstopps sind nicht dabei.
 */
final readonly class FlightRoute
{
    /**
     * @param non-empty-list<FlightLeg> $legs
     * @param int                       $reserve Verbrauch vom Ziel zum nächsten eigenen Planeten
     * @param int                       $wayBack Verbrauch vom Ziel zurück zum letzten Halt, falls er eigen ist
     * @param int                       $laterCargo T-328: Fracht je Rohstoff, die spätere Etappen auch mit vollen Tanks brauchen
     * @param array<string, int>        $cargoUse   T-328, nur in Vorschauen: was bis zum Ziel aus der Fracht kommt, ResourceType-Wert => Menge
     * @param array<string, int>        $cargoHome  T-328, nur in Vorschauen: was dazu für den Weg vom Ziel zum nächsten eigenen Planeten an Fracht bleiben muss
     * @param list<StopRefuel>          $refuels    T-332, nur in Vorschauen: was die Flotte an jedem Zwischenstopp tankt, in der Reihenfolge von `stops()`
     * @param list<RouteName>           $names      T-332, nur in Vorschlägen
     * @param bool                      $dependsOnStops T-379, nur bei Handelsrouten: welche Route gilt, hängt am Vorrat von Zwischenstopps
     */
    public function __construct(
        public array $legs,
        public int $reserve,
        private int $wayBack,
        public int $laterCargo = 0,
        public array $cargoUse = [],
        public array $cargoHome = [],
        public array $refuels = [],
        public array $names = [],
        public bool $dependsOnStops = false,
    ) {
    }

    public function first(): FlightLeg
    {
        return $this->legs[0];
    }

    /**
     * @param array<string, int> $cargoUse
     * @param array<string, int> $cargoHome
     * @param list<StopRefuel>   $refuels
     */
    public function withSupplyUse(array $cargoUse, array $cargoHome, array $refuels): self
    {
        return new self($this->legs, $this->reserve, $this->wayBack, $this->laterCargo, $cargoUse, $cargoHome, $refuels, $this->names, $this->dependsOnStops);
    }

    /** T-332 */
    public function named(RouteName ...$names): self
    {
        return new self($this->legs, $this->reserve, $this->wayBack, $this->laterCargo, $this->cargoUse, $this->cargoHome, $this->refuels, array_values($names), $this->dependsOnStops);
    }

    /**
     * T-358: Mit Vorrat für den Rückflug vom Ziel.
     *
     * @param int $laterCargo Fracht je Rohstoff, die damit nach der ersten Etappe noch nötig ist
     */
    public function withReturnSupplies(int $supplies, int $laterCargo): self
    {
        return new self($this->legs, $supplies, $this->wayBack, $laterCargo, $this->cargoUse, $this->cargoHome, $this->refuels, $this->names, $this->dependsOnStops);
    }

    /** T-379 */
    public function dependingOnStops(): self
    {
        return new self($this->legs, $this->reserve, $this->wayBack, $this->laterCargo, $this->cargoUse, $this->cargoHome, $this->refuels, $this->names, true);
    }

    /** T-332: Was der knappste Stopp nach dem Tanken behält. Ohne Stopp wird nirgends etwas knapp. */
    public function surplus(): int
    {
        return $this->refuels === [] ? PHP_INT_MAX : min(array_map(static fn (StopRefuel $refuel): int => $refuel->left, $this->refuels));
    }

    /** T-328: Der Rest der Route ab dem ersten Halt, NULL nach der letzten Etappe. */
    public function afterFirst(): ?self
    {
        return count($this->legs) === 1 ? null : new self(array_slice($this->legs, 1), $this->reserve, $this->wayBack);
    }

    /** @return list<FlightSegment> T-333: alle Abschnitte bis zum Ziel */
    public function segments(): array
    {
        return array_merge(...array_map(static fn (FlightLeg $leg): array => $leg->flight->segments, $this->legs));
    }

    /** @return list<Planet> eigene Planeten, an denen getankt wird */
    public function stops(): array
    {
        return array_map(static fn (FlightLeg $leg): Planet => $leg->target, array_slice($this->legs, 0, -1));
    }

    /** @return list<string> T-332: Planeten-IDs, so speichert die Flotte die gewählte Route */
    public function stopIds(): array
    {
        return array_map(static fn (Planet $stop): string => (string) $stop->getId(), $this->stops());
    }

    public function destination(): Planet|SolarSystem
    {
        return $this->legs[count($this->legs) - 1]->target;
    }

    public function seconds(): int
    {
        return array_sum(array_map(static fn (FlightLeg $leg): int => $leg->flight->seconds, $this->legs));
    }

    /** Zum Vergleichen, ohne Rundung je Etappe. */
    public function exactSeconds(): float
    {
        return array_sum(array_map(static fn (FlightLeg $leg): float => $leg->flight->exactSeconds, $this->legs));
    }

    /** Je Etappe aufgerundet, wie der Verbrauch. */
    public function ticks(): int
    {
        return array_sum(array_map(static fn (FlightLeg $leg): int => $leg->flight->ticks(), $this->legs));
    }

    /** Verbrauch je Schiff und je Wasser, Nahrung und Sauerstoff bis zum Ziel. */
    public function supplies(): int
    {
        return array_sum(array_map(static fn (FlightLeg $leg): int => $leg->flight->supplies(), $this->legs));
    }

    /** Was nach der ersten Etappe im Tank bleiben muss. Ein Zwischenstopp ist ein eigener Planet und braucht nichts. */
    public function firstReserve(): int
    {
        return count($this->legs) === 1 ? $this->reserve : 0;
    }

    /** Was über die erste Etappe hinaus in den Tank soll, wenn der Bestand reicht: weitere Etappen oder der Rückweg. */
    public function firstTopUp(): int
    {
        return count($this->legs) === 1
            ? $this->wayBack
            : $this->supplies() - $this->first()->flight->supplies() + $this->reserve;
    }
}
