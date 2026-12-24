<?php

declare(strict_types=1);

namespace App\Tick\Service;

use App\Common\Exception\InvalidTimeAdvanceException;
use App\Common\Interface\AdvanceableClockInterface;
use App\Player\Exception\PlayerNotFoundException;
use App\Player\Repository\PlayerRepository;
use App\Player\ValueObject\PlayerId;
use App\Tick\ValueObject\TimeAdvanceResult;

/**
 * T-198: Zeit vorspulen — einziger Einstieg für Konsole und Web.
 *
 * T-209: Verschiebt die Weltuhr und holt dann alle fälligen Ticks nach, einen je 15 Minuten.
 */
readonly class TimeAdvanceService
{
    /** Längster Sprung auf einmal: 7 Spieltage. */
    public const MAX_SECONDS = 604_800;

    public function __construct(
        private AdvanceableClockInterface $clock,
        private PlayerRepository $playerRepository,
        private WorldTickStore $tickStore,
        private WorldTickService $worldTicks,
    ) {
    }

    public function advance(PlayerId $playerId, int $seconds): TimeAdvanceResult
    {
        if ($seconds <= 0) {
            throw InvalidTimeAdvanceException::notPositive($seconds);
        }
        if ($seconds > self::MAX_SECONDS) {
            throw InvalidTimeAdvanceException::tooLong($seconds, self::MAX_SECONDS);
        }
        if ($this->playerRepository->find($playerId) === null) {
            throw new PlayerNotFoundException($playerId);
        }

        // Vor dem Vorspulen: sonst begänne die Zählung erst danach und der Sprung brächte keinen Tick.
        $this->tickStore->start($this->clock->now());
        $this->clock->advanceSeconds($seconds);

        return $this->worldTicks->advanceTo($this->clock->now(), $playerId);
    }
}
