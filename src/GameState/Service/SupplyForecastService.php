<?php

declare(strict_types=1);

namespace App\GameState\Service;

use App\GameState\ValueObject\SupplyWarning;
use App\Planet\Model\Planet;
use App\Resource\Service\PopulationConsumptionConfig;
use App\Resource\Service\RenewableProductionConfig;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Repository\ShipRepository;
use App\Tick\Processor\ShipSupplyProcessor;
use DateTimeImmutable;

/**
 * T-259: Versorgungswarnung für Wasser und Nahrung beim heutigen Stand (Bevölkerung, fertige
 * Gebäude und angedockte Schiffe bleiben gleich). Nur lesend.
 */
readonly class SupplyForecastService
{
    /** Ein Spieltag. */
    public const WARNING_TICKS = 96;

    public function __construct(
        private PopulationConsumptionConfig $consumption,
        private RenewableProductionConfig $production,
        private ShipRepository $shipRepository,
    ) {
    }

    /** @return list<SupplyWarning> */
    public function getWarnings(Planet $planet, DateTimeImmutable $now): array
    {
        $population = $planet->getPopulation();
        if ($population->getTotal() === 0) {
            return [];
        }

        $shipDemand = 0;
        foreach ($this->shipRepository->findByPlanet($planet) as $ship) {
            if ($ship->isReady($now)) {
                $shipDemand += ShipSupplyProcessor::CONSUMPTION_PER_TICK;
            }
        }

        $warnings = [];
        foreach ([ResourceType::WATER, ResourceType::FOOD] as $resource) {
            $output = $this->production->getOutputPerTick($planet, $resource, $now);
            $demand = $this->consumption->getDemandPerTick($resource, $planet->getType(), $population->getTotal());
            $capDemand = $this->consumption->getDemandPerTick($resource, $planet->getType(), $population->getCap());

            $ticksLeft = $this->ticksLeft($planet, $resource, $output, $demand, $shipDemand, $now);
            $capNotCovered = $output < $capDemand + $shipDemand;

            if ($ticksLeft !== null || $capNotCovered) {
                $warnings[] = new SupplyWarning($resource, $ticksLeft, $capNotCovered);
            }
        }

        return $warnings;
    }

    /**
     * Spielt die nächsten Ticks in der Reihenfolge der TickEngine nach: Produktion bis zur
     * Lager-Obergrenze, dann Bevölkerung, dann Schiffe.
     *
     * @return int|null Ticks, in denen die Bevölkerung noch voll versorgt ist, `null` ab WARNING_TICKS
     */
    private function ticksLeft(
        Planet $planet,
        ResourceType $resource,
        int $output,
        int $demand,
        int $shipDemand,
        DateTimeImmutable $now,
    ): ?int {
        $initial = $planet->getResourceAmount($resource);
        $limit = $planet->getStorageLimitQuantity($resource, $now);
        $free = $planet->maxAddableQuantity($resource, PHP_INT_MAX, $now);

        $stock = $initial;
        for ($tick = 0; $tick < self::WARNING_TICKS; $tick++) {
            // Verbrauch macht auch im Lager wieder Platz.
            $room = max(0, min($limit - $stock, $free + $initial - $stock));
            $stock += min($output, $room);
            if ($stock < $demand) {
                return $tick;
            }
            $stock = max(0, $stock - $demand - $shipDemand);
        }

        return null;
    }
}
