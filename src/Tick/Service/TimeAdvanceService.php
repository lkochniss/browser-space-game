<?php

declare(strict_types=1);

namespace App\Tick\Service;

use App\Common\Exception\InvalidTimeAdvanceException;
use App\Common\Interface\AdvanceableClockInterface;
use App\Crew\Service\CrewTrainingCompletionService;
use App\Discovery\Service\TelescopeDiscoveryService;
use App\Fleet\Service\FleetArrivalService;
use App\GameState\Model\GameState;
use App\Player\Exception\PlayerNotFoundException;
use App\Player\Repository\PlayerRepository;
use App\Player\ValueObject\PlayerId;
use App\Research\Service\ResearchCompletionService;
use App\Ship\Service\SalvageProcessor;
use App\Tick\Engine\TickEngine;
use App\Tick\ValueObject\TimeAdvanceResult;

/**
 * T-198: Zeit vorspulen — einziger Einstieg für Konsole und Web.
 *
 * Ein Aufruf ist genau ein Produktions-Tick, egal wie weit die Uhr springt.
 * Die Reihenfolge (TickEngine, dann die globalen Tick-Services) ist Teil des
 * Verhaltens.
 */
readonly class TimeAdvanceService
{
    public function __construct(
        private AdvanceableClockInterface $clock,
        private PlayerRepository $playerRepository,
        private TickEngine $tickEngine,
        private FleetArrivalService $fleetArrival,
        private SalvageProcessor $salvageProcessor,
        private TelescopeDiscoveryService $telescopeDiscovery,
        private ResearchCompletionService $researchCompletion,
        private CrewTrainingCompletionService $crewTrainingCompletion,
    ) {
    }

    public function advance(PlayerId $playerId, int $seconds): TimeAdvanceResult
    {
        if ($seconds <= 0) {
            throw InvalidTimeAdvanceException::notPositive($seconds);
        }

        $player = $this->playerRepository->find($playerId)
            ?? throw new PlayerNotFoundException($playerId);

        $this->clock->advanceSeconds($seconds);

        $this->tickEngine->run(new GameState(player: $player, clock: $this->clock));
        $arrived = $this->fleetArrival->resolveArrivedFleets();
        $salvaged = $this->salvageProcessor->runTick();
        $discovered = $this->telescopeDiscovery->runTickForPlayer($player);
        $researched = $this->researchCompletion->runTickForPlayer($player);
        $trained = $this->crewTrainingCompletion->runTick();

        return new TimeAdvanceResult(
            now: $this->clock->now(),
            fleetsArrived: $arrived,
            salvagesProcessed: $salvaged,
            systemsDiscovered: $discovered,
            researchCompleted: $researched,
            crewTrained: $trained,
        );
    }
}
