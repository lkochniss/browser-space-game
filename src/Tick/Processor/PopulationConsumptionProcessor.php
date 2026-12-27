<?php

declare(strict_types=1);

namespace App\Tick\Processor;

use App\Common\Service\SoftCapConfig;
use App\Planet\Model\Planet;
use App\Resource\Service\PopulationConsumptionConfig;
use App\Resource\Service\StockLedger;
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

        // Der Mangel zählt nicht mehrfach: es gilt der größte fehlende Anteil.
        $missingShare = 0.0;
        foreach ($this->config->getSupplies($planet->getType()) as $resource) {
            $needed = $this->config->getDemandPerTick($resource, $planet->getType(), $total);
            $consumed = $this->stock->consume($planet, $resource, $needed);
            if ($consumed < $needed) {
                $missingShare = max($missingShare, ($needed - $consumed) / $needed);
            }
        }

        if ($missingShare > 0.0) {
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

        // T-285: unter der Grenze mindestens 1, sonst rundet das Wachstum kurz davor auf 0.
        return max(1, (int) round($delta));
    }
}

