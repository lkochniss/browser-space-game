<?php

declare(strict_types=1);

namespace App\Building\Service;

use App\Player\Model\Player;
use App\Research\Repository\PlayerResearchRepository;

/**
 * T-365: Wie viele Aufträge je Planet gleichzeitig laufen und wie viele warten dürfen. Beides kommt nur aus eigener
 * Forschung, nicht aus HQ oder Logistik.
 */
readonly class BuildQueueCapCalculator
{
    public const WAITING_RESEARCH = 'build_planning';
    public const PARALLEL_RESEARCH = 'parallel_construction';

    private const BASE_WAITING = 2;

    /** Laufende und wartende Aufträge zusammen. */
    private const MAX_TOTAL = 6;

    public function __construct(
        private PlayerResearchRepository $playerResearchRepository,
    ) {
    }

    /** So viele Aufträge laufen höchstens gleichzeitig. */
    public function running(?Player $player): int
    {
        return $this->levelOf($player, self::PARALLEL_RESEARCH) > 0 ? 2 : 1;
    }

    /** So viele Aufträge warten höchstens. */
    public function waiting(?Player $player): int
    {
        return min(self::BASE_WAITING + $this->levelOf($player, self::WAITING_RESEARCH), self::MAX_TOTAL - $this->running($player));
    }

    private function levelOf(?Player $player, string $slug): int
    {
        return $player === null ? 0 : $this->playerResearchRepository->findOneByPlayerAndSlug($player, $slug)?->getLevel() ?? 0;
    }
}
