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
     */
    public function __construct(
        public array $legs,
        private int $reserve,
        private int $wayBack,
        public int $laterCargo = 0,
        public array $cargoUse = [],
        public array $cargoHome = [],
    ) {
    }

    public function first(): FlightLeg
    {
        return $this->legs[0];
    }

    /**
     * @param array<string, int> $cargoUse
     * @param array<string, int> $cargoHome
     */
    public function withCargoUse(array $cargoUse, array $cargoHome): self
    {
        return new self($this->legs, $this->reserve, $this->wayBack, $this->laterCargo, $cargoUse, $cargoHome);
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

    public function destination(): Planet|SolarSystem
    {
        return $this->legs[count($this->legs) - 1]->target;
    }

    public function seconds(): int
    {
        return array_sum(array_map(static fn (FlightLeg $leg): int => $leg->flight->seconds, $this->legs));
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
