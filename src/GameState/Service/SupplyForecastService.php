<?php

declare(strict_types=1);

namespace App\GameState\Service;

use App\GameState\ValueObject\SupplyWarning;
use App\Planet\Model\Planet;
use App\Resource\Service\PopulationConsumptionConfig;
use App\Resource\Service\RenewableProductionConfig;
use App\Resource\ValueObject\ResourceType;
use DateTimeImmutable;

/**
 * T-259: Versorgungswarnung für Wasser, Nahrung und, wo ihn die Bevölkerung verbraucht (T-338), Sauerstoff beim heutigen Stand (Bevölkerung, fertige
 * Gebäude bleiben gleich). Schiffe zählen nicht, im Hafen verbrauchen sie nichts (T-287). Nur lesend.
 */
readonly class SupplyForecastService
{
    /** Ein Spieltag. */
    public const WARNING_TICKS = 96;

    public function __construct(
        private PopulationConsumptionConfig $consumption,
        private RenewableProductionConfig $production,
    ) {
    }

    /** @return list<SupplyWarning> */
    public function getWarnings(Planet $planet, DateTimeImmutable $now): array
    {
        $population = $planet->getPopulation();
        if ($population->getTotal() === 0) {
            return [];
        }

        $warnings = [];
        foreach ($this->consumption->getSupplies($planet->getType()) as $resource) {
            $output = $this->production->getOutputPerTick($planet, $resource, $now);
            $capDemand = $this->consumption->getDemandPerTick($resource, $planet->getType(), $population->getCap());

            $ticksLeft = $this->ticksLeft($planet, $resource, $now);
            $capNotCovered = $output < $capDemand;

            if ($ticksLeft !== null || $capNotCovered) {
                $warnings[] = new SupplyWarning($resource, $ticksLeft, $capNotCovered);
            }
        }

        return $warnings;
    }

    /**
     * Spielt die nächsten Ticks in der Reihenfolge der TickEngine nach: Produktion bis zur
     * Lager-Obergrenze, dann Bevölkerung.
     *
     * @return int|null Ticks, in denen die Bevölkerung noch voll versorgt ist, `null` ab WARNING_TICKS
     */
    public function ticksLeft(Planet $planet, ResourceType $resource, DateTimeImmutable $now): ?int
    {
        $demand = $this->consumption->getDemandPerTick($resource, $planet->getType(), $planet->getPopulation()->getTotal());
        $initial = $planet->getResourceAmount($resource);
        if ($initial >= $demand * self::WARNING_TICKS) {
            return null;
        }
        $output = $this->production->getOutputPerTick($planet, $resource, $now);
        $limit = $planet->getStorageLimitQuantity($resource, $now);
        $free = $planet->maxAddableQuantity($resource, PHP_INT_MAX, $now);
        // T-348: Trägt die Produktion den Verbrauch und passt er ins Lager, geht der Vorrat nie aus. Die Gouverneure fragen das jeden Tick.
        if ($output >= $demand && min($limit, $free + $initial) >= $demand) {
            return null;
        }

        $stock = $initial;
        for ($tick = 0; $tick < self::WARNING_TICKS; $tick++) {
            // Verbrauch macht auch im Lager wieder Platz.
            $room = max(0, min($limit - $stock, $free + $initial - $stock));
            $stock += min($output, $room);
            if ($stock < $demand) {
                return $tick;
            }
            $stock -= $demand;
        }

        return null;
    }
}
