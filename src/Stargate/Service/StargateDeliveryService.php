<?php

declare(strict_types=1);

namespace App\Stargate\Service;

use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Repository\ShipRepository;
use App\SolarSystem\Service\OuterClusterService;
use App\Stargate\Repository\StargateRepository;
use App\Stargate\ValueObject\StargateReward;
use DateTimeImmutable;
use LogicException;

/** T-279: Nimmt vom Lager der Heimat, was der laufenden Stufe fehlt, und schließt sie ab. */
readonly class StargateDeliveryService
{
    public function __construct(
        private StargateRepository $stargates,
        private StargateStageConfig $stages,
        private StargateBonuses $bonuses,
        private ShipRepository $ships,
        private StockLedger $stock,
        private OuterClusterService $outerClusters,
    ) {
    }

    /** Im Probelauf der Vorschau (T-310) ändert sich nur der Bestand der Kopie, das Tor bleibt, wie es ist. */
    public function deliverFrom(Planet $home, ?DateTimeImmutable $now = null): void
    {
        $player = $home->getPlayer();
        $gate = $player === null ? null : $this->stargates->findByPlayer($player);
        $number = $gate?->getRunningStage();
        if ($number === null || $gate->isPaused()) {
            return;
        }

        $stage = $this->stages->find($number) ?? throw new LogicException(sprintf('Stargate stage %d is not configured.', $number));
        $complete = true;
        foreach ($stage->cost as $value => $amount) {
            $type = ResourceType::from($value);
            $missing = max(0, $amount - $gate->getDelivered($type));
            $taken = $this->stock->consume($home, $type, $missing);
            $complete = $complete && $taken === $missing;
            if ($taken > 0 && !$this->stock->isTrial()) {
                $gate->deliver($type, $taken);
            }
        }
        if (!$complete || $this->stock->isTrial()) {
            return;
        }

        $gate->completeStage();
        if ($stage->reward === StargateReward::CARGO_VOLUME) {
            $this->enlargeHolds($player);
        }
        if ($stage->reward === StargateReward::OUTER_CLUSTER) {
            $gateSystem = $home->getSolarSystem() ?? throw new LogicException('The home planet has no solar system.');
            $this->outerClusters->open($player, $gateSystem, $stage->rewardAmount, $now);
        }
    }

    /** Der Laderaum steht am Schiff. Neue Schiffe bekommen ihn beim Bau, vorhandene hier, auch fliegende und unfertige. */
    private function enlargeHolds(Player $player): void
    {
        foreach ($this->ships->findOwnedBy($player) as $ship) {
            if ($ship->isTransport()) {
                $ship->enlargeHold($this->bonuses->cargoVolume($player, $ship->getType()));
            }
        }
    }
}
