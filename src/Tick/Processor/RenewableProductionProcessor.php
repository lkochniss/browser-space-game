<?php

declare(strict_types=1);

namespace App\Tick\Processor;

use App\Planet\Model\Planet;
use App\Resource\Service\RenewableProductionConfig;
use App\Resource\Service\StockLedger;
use App\Tick\Interface\TickProcessorInterface;
use DateTimeImmutable;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * T-097a: Renewable-Production (W/F/O).
 *
 * Pro Tick: für jeden konfigurierten Producer-Building-Type:
 *  - Sum-of-Levels über alle ready Buildings dieses Typs auf dem Planeten
 *  - Output = Σlevel × baseRate
 *  - Bei vollem Lager pausiert die Erzeugung (T-213)
 *
 * Reihenfolge: läuft vor PopulationConsumptionProcessor, damit frische W/F sofort konsumiert
 * werden. Die Reihenfolge aller Processors steht als AsTaggedItem-Priorität an den Klassen
 * (höher läuft früher, siehe docs/development/reference/tick.md).
 */
#[AsTaggedItem(priority: 60)]
readonly class RenewableProductionProcessor implements TickProcessorInterface
{
    public function __construct(
        private RenewableProductionConfig $config,
        private StockLedger $stock = new StockLedger(),
    ) {
    }

    public function process(Planet $planet, ?DateTimeImmutable $now = null): void
    {
        // T-065 Power-Throttle: bei Unter-Versorgung drosselt Renewable-Produktion.
        $powerThrottle = $planet->getPowerThrottleRatio($now);
        if ($powerThrottle <= 0.0) {
            return;
        }

        foreach ($this->config->entries() as $entry) {
            $totalLevel = 0;
            foreach ($planet->getBuildings() as $b) {
                if ($b->getType() !== $entry['building']) {
                    continue;
                }
                if (!$b->isReady($now)) {
                    continue;
                }
                $totalLevel += $b->getLevel();
            }
            if ($totalLevel === 0) {
                continue;
            }

            // T-065: Power-Throttle wirkt vor der Lager-Obergrenze.
            $produced = (int) floor($totalLevel * $entry['baseRate'] * $powerThrottle);
            if ($produced <= 0) {
                continue;
            }
            $this->stock->produce($planet, $entry['resource'], $produced, $now);
        }
    }
}
