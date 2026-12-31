<?php

declare(strict_types=1);

namespace App\GameState\Service;

use App\GameState\ValueObject\StargateStageView;
use App\Player\Model\Player;
use App\Resource\ValueObject\ResourceType;
use App\Stargate\Repository\StargateRepository;
use App\Stargate\Service\StargateService;
use App\Stargate\Service\StargateStageConfig;
use App\Stargate\ValueObject\StargateStageState;

/** T-279: Alle Stufen des Sternentors mit Menge, Lieferstand, Belohnung und Zustand. Nur lesend. */
readonly class StargateOverviewService
{
    public function __construct(
        private StargateStageConfig $stages,
        private StargateRepository $stargates,
        private StargateService $service,
        private RefusalText $refusals,
    ) {
    }

    /** @return list<StargateStageView> */
    public function stages(Player $player): array
    {
        $gate = $this->stargates->findByPlayer($player);
        $views = [];
        foreach ($this->stages->all() as $stage) {
            $isDone = $stage->number <= ($gate?->getCompletedStages() ?? 0);
            $isStarted = $stage->number === $gate?->getRunningStage();
            $blocker = $isDone || $isStarted ? null : $this->service->findBlocker($player, $stage->number);

            $goods = [];
            foreach ($stage->cost as $value => $amount) {
                $type = ResourceType::from($value);
                $goods[] = ['resource' => $type, 'amount' => $amount, 'delivered' => match (true) {
                    $isDone => $amount,
                    $isStarted => $gate->getDelivered($type),
                    default => 0,
                }];
            }
            $views[] = new StargateStageView(
                $stage->number,
                $stage->name,
                $goods,
                $stage->reward->describe($stage->rewardAmount),
                match (true) {
                    $isDone => StargateStageState::DONE,
                    $isStarted => $gate->isPaused() ? StargateStageState::PAUSED : StargateStageState::RUNNING,
                    $blocker !== null => StargateStageState::LOCKED,
                    default => StargateStageState::AVAILABLE,
                },
                $blocker === null ? null : $this->refusals->for($blocker),
            );
        }

        return $views;
    }
}
