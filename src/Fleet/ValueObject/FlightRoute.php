<?php

declare(strict_types=1);

namespace App\Fleet\ValueObject;

use App\Planet\Model\Planet;

/**
 * T-307: Weg zum Ziel, direkt oder über eigene Planeten. Wartezeiten an Zwischenstopps sind nicht dabei.
 */
final readonly class FlightRoute
{
    /**
     * @param non-empty-list<FlightLeg> $legs
     * @param int                       $reserve Verbrauch vom Ziel zum nächsten eigenen Planeten
     * @param int                       $wayBack Verbrauch vom Ziel zurück zum letzten Halt, falls er eigen ist
     */
    public function __construct(
        public array $legs,
        private int $reserve,
        private int $wayBack,
    ) {
    }

    public function first(): FlightLeg
    {
        return $this->legs[0];
    }

    /** @return list<Planet> */
    public function stops(): array
    {
        return array_map(static fn (FlightLeg $leg): Planet => $leg->target, array_slice($this->legs, 0, -1));
    }

    public function destination(): Planet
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
