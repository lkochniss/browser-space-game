<?php

declare(strict_types=1);

namespace App\Tick\Processor;

use App\Building\Service\ResourceBuildingMap;
use App\Building\Service\ResourceProductionHelper;
use App\Common\Service\SoftCapConfig;
use App\Planet\Model\Planet;
use App\Resource\Service\ResourceProductionConfig;
use App\Resource\Service\StockLedger;
use App\Tick\Interface\TickProcessorInterface;
use App\Tick\Policy\BasicResourceExtractionPolicy;
use DateTimeImmutable;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 50)]
readonly class ResourceProductionProcessor implements TickProcessorInterface
{
    public function __construct(
        private BasicResourceExtractionPolicy $policy,
        private ResourceBuildingMap $resourceBuildingMap,
        private ResourceProductionConfig $resourceProductionConfig,
        private ResourceProductionHelper $resourceProductionHelper,
        private SoftCapConfig $softCap = new SoftCapConfig(),
        private StockLedger $stock = new StockLedger(),
    ) {
    }

    public function process(Planet $planet, ?DateTimeImmutable $now = null): void
    {
        // T-065 Power-Throttle: bei Unter-Versorgung drosselt Mining proportional.
        $powerThrottle = $planet->getPowerThrottleRatio($now);
        if ($powerThrottle <= 0.0) {
            return;
        }

        foreach ($planet->getResourceDeposits() as $deposit) {
            if (!$this->policy->canExtract($deposit, $planet->getBuildings())) {
                continue;
            }

            $resourceType = $deposit->getResourceType();

            $desired = 0.0;
            $buildings = $this->resourceProductionHelper->getBuildingsForResourceOnPlanet($planet, $resourceType);
            $typeMulti = $planet->getEffectiveMiningMultiplier($resourceType, $now); // T-063
            $resource = $planet->getResource($resourceType);
            // T-151: Stockpile-Soft-Cap drosselt Mining bei großen Lagerbeständen
            $stockpileMulti = $this->softCap->miningMultiplier($resource->getAmount());

            foreach ($buildings as $building) {
                // T-062: Building wirkt nur wenn ready
                if (!$building->isReady($now)) {
                    continue;
                }
                $baseValue = $this->resourceProductionConfig->getBaseProduction($resourceType);
                $multiplier = $this->resourceBuildingMap->getMultiplier($resourceType, $building->getType());
                $desired += $baseValue * $building->getLevel() * $multiplier * $typeMulti * $stockpileMulti;
            }

            // T-065: Power-Throttle wirkt vor der Lager-Obergrenze.
            $desired *= $powerThrottle;

            if ($desired <= 0) {
                continue;
            }

            $extracted = (int) min($desired, $deposit->getAmount());

            if ($extracted <= 0) {
                continue;
            }

            // T-213: Ein volles Lager hält die Förderung nicht an, der Überschuss verfällt.
            $this->stock->mine($planet, $deposit, $extracted, $now);
        }
    }
}
