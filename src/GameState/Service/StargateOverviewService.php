<?php

declare(strict_types=1);

namespace App\GameState\Service;

use App\Common\Interface\ClockInterface;
use App\GameState\ValueObject\DurationLabel;
use App\GameState\ValueObject\StargateStageView;
use App\Player\Model\Player;
use App\Resource\ValueObject\ResourceType;
use App\Stargate\Repository\StargateRepository;
use App\Stargate\Service\StargateService;
use App\Stargate\Service\StargateStageConfig;
use App\Stargate\ValueObject\StargateStageState;
use App\Tick\Engine\TickEngine;
use App\Tick\Service\TickPreviewService;

/** T-279: Alle Stufen des Sternentors mit Menge, Lieferstand, Belohnung und Zustand. Nur lesend. */
readonly class StargateOverviewService
{
    public function __construct(
        private StargateStageConfig $stages,
        private StargateRepository $stargates,
        private StargateService $service,
        private RefusalText $refusals,
        private TickPreviewService $tickPreview,
        private TickEngine $tickEngine,
        private ClockInterface $clock,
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
                }, 'forecast' => null];
            }
            if ($isStarted) {
                $goods = $this->withForecast($player, $goods, $gate->isPaused());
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

    /**
     * T-386: Zufluss je Tick und geschätzte Restzeit je offenem Gut. Vorrat der Heimat zählt zur Restzeit mit. Ändert nichts.
     *
     * @param list<array{resource: ResourceType, amount: int, delivered: int, forecast: string|null}> $goods
     *
     * @return list<array{resource: ResourceType, amount: int, delivered: int, forecast: string|null}>
     */
    private function withForecast(Player $player, array $goods, bool $paused): array
    {
        $home = null;
        foreach ($player->getPlanets() as $planet) {
            $home = $planet->isHomePlanet() ? $planet : $home;
        }
        $missing = [];
        foreach ($goods as $good) {
            if ($good['amount'] > $good['delivered']) {
                $missing[$good['resource']->value] = $good['amount'] - $good['delivered'];
            }
        }
        if ($home === null || $missing === []) {
            return $goods;
        }

        $inflows = $this->tickPreview->inflow($home, $missing, $this->clock->now());
        foreach ($goods as $i => $good) {
            $value = $good['resource']->value;
            if (!isset($missing[$value])) {
                continue;
            }
            $inflow = $inflows[$value];
            $rest = max(0, $missing[$value] - $home->getResourceAmount($good['resource']));
            $ticks = match (true) {
                $rest === 0 => 1,
                $inflow > 0 => (int) ceil($rest / $inflow),
                default => null,
            };
            $goods[$i]['forecast'] = sprintf('Zufluss %d je Tick', $inflow) . match (true) {
                $paused => '',
                $ticks === null => ', kommt nicht nach',
                default => sprintf(
                    ', noch etwa %d %s (%s)',
                    $ticks,
                    $ticks === 1 ? 'Tick' : 'Ticks',
                    DurationLabel::fromSeconds($ticks * $this->tickEngine->getIntervalSeconds()),
                ),
            };
        }

        return $goods;
    }
}
