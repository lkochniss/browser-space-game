<?php

declare(strict_types=1);

namespace App\Tick\Processor;

use App\Building\Service\ResourceBuildingMap;
use App\Building\Service\ResourceProductionHelper;
use App\Common\Service\SoftCapConfig;
use App\Planet\Model\Planet;
use App\Resource\Service\MiningResearch;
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
        private MiningResearch $miningResearch,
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

        $research = null;
        foreach ($planet->getResourceDeposits() as $deposit) {
            if (!$this->policy->canExtract($deposit, $planet->getBuildings())) {
                continue;
            }

            $resourceType = $deposit->getResourceType();

            $desired = 0.0;
            $buildings = $this->resourceProductionHelper->getBuildingsForResourceOnPlanet($planet, $resourceType);
            $typeMulti = $planet->getEffectiveMiningMultiplier($resourceType, $now); // T-063
            // T-151: Stockpile-Soft-Cap drosselt Mining bei großen Lagerbeständen
            $stockpileMulti = $this->softCap->miningMultiplier($planet->getResourceAmount($resourceType));

            foreach ($buildings as $building) {
                $baseValue = $this->resourceProductionConfig->getBaseProduction($resourceType);
                $multiplier = $this->resourceBuildingMap->getMultiplier($resourceType, $building->getType());
                $desired += $baseValue * $building->getEffectiveLevel($now) * $multiplier * $typeMulti * $stockpileMulti;
            }

            // T-065: Power-Throttle wirkt vor der Lager-Obergrenze.
            $desired *= $powerThrottle;
            // T-301: Abgefragt nur, wenn hier überhaupt eine Mine steht.
            $desired *= $research ??= $this->miningResearch->multiplierOf($planet->getPlayer());

            if ($desired <= 0) {
                continue;
            }

            // Gerundet, sonst wird aus genau 22 durch den Gleitkommafehler 21.
            $extracted = (int) min(round($desired, 6), $deposit->getAmount());

            if ($extracted <= 0) {
                continue;
            }

            // T-213: Bei vollem Lager pausiert die Mine, das Vorkommen bleibt.
            $this->stock->mine($planet, $deposit, $extracted, $now);
        }
    }
}
