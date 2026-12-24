<?php

declare(strict_types=1);

namespace App\Tick\Processor;

use App\Common\Service\SoftCapConfig;
use App\Planet\Model\Planet;
use App\Resource\Service\PopulationConsumptionConfig;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Tick\Interface\TickProcessorInterface;
use DateTimeImmutable;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 30)]
readonly class PopulationConsumptionProcessor implements TickProcessorInterface
{
    public function __construct(
        private PopulationConsumptionConfig $config,
        private SoftCapConfig $softCap = new SoftCapConfig(),
        private StockLedger $stock = new StockLedger(),
    ) {
    }

    public function process(Planet $planet, ?DateTimeImmutable $now = null): void
    {
        $pop = $planet->getPopulation();
        $total = $pop->getTotal();

        if ($total === 0) {
            return;
        }

        $waterPerCap = $this->config->getPerCapita(ResourceType::WATER)
            * $planet->getType()->getConsumptionMultiplier(ResourceType::WATER);
        $foodPerCap = $this->config->getPerCapita(ResourceType::FOOD)
            * $planet->getType()->getConsumptionMultiplier(ResourceType::FOOD);

        $waterNeeded = (int) ceil($total * $waterPerCap);
        $foodNeeded = (int) ceil($total * $foodPerCap);

        $waterShortage = max(0, $waterNeeded - $planet->getResourceAmount(ResourceType::WATER));
        $foodShortage = max(0, $foodNeeded - $planet->getResourceAmount(ResourceType::FOOD));

        $this->stock->consume($planet, ResourceType::WATER, $waterNeeded);
        $this->stock->consume($planet, ResourceType::FOOD, $foodNeeded);

        if ($waterShortage > 0 || $foodShortage > 0) {
            // Wasser und Nahrung zählen nicht doppelt: es gilt der größere fehlende Anteil.
            $missingShare = max(
                $waterNeeded > 0 ? $waterShortage / $waterNeeded : 0.0,
                $foodNeeded > 0 ? $foodShortage / $foodNeeded : 0.0,
            );
            $this->stock->killPopulation($planet, $this->calculateDeaths($total, $missingShare));
            return;
        }

        $delta = $this->logisticGrowthDelta($total, $pop->getCap(), $planet->getEffectivePopGrowthMultiplier());
        if ($delta > 0) {
            $this->stock->growPopulation($planet, $delta);
        }
    }

    /**
     * T-265: Hunger wirkt langsam. Abgerundet, mindestens 1.
     */
    private function calculateDeaths(int $total, float $missingShare): int
    {
        return max(1, (int) floor($total * $this->config->getStarvationRate() * $missingShare));
    }

    private function logisticGrowthDelta(int $total, int $cap, float $typeGrowthMultiplier): int
    {
        if ($cap <= 0 || $total >= $cap) {
            return 0;
        }

        // T-063: Effective Rate = base × PlanetType-Bonus (× sizeFactor)
        // T-151: Soft-Cap-Multiplier ab 1M Pop drosselt zusätzlich.
        $rate = $this->config->getLogisticGrowthRate()
            * $typeGrowthMultiplier
            * $this->softCap->popGrowthMultiplier($total);
        $delta = $rate * $total * (1.0 - $total / $cap);

        return (int) round($delta);
    }
}

