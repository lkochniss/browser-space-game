<?php

declare(strict_types=1);

namespace App\Resource\Service;

use App\Player\Model\Player;
use App\Research\Repository\PlayerResearchRepository;
use App\Research\ValueObject\BenefitCurve;

/**
 * T-301: Fördertechnik, Forschung ohne Stufengrenze. Alle Minen des Spielers fördern mehr aus ihren Vorkommen.
 * T-302: Schmelzen und Raffinerien verarbeiten nach derselben Kurve mehr.
 */
readonly class MiningResearch
{
    public const NODE = 'mining_efficiency';

    /** Abbau und Verarbeitung plus 200 % mal L / (L + 4). */
    private const MAX_BONUS = 2.0;

    public function __construct(private PlayerResearchRepository $research)
    {
    }

    public function multiplierOf(?Player $player): float
    {
        if ($player === null) {
            return 1.0;
        }

        return self::multiplier($this->research->findOneByPlayerAndSlug($player, self::NODE)?->getLevel() ?? 0);
    }

    public static function multiplier(int $level): float
    {
        return 1.0 + BenefitCurve::early($level, self::MAX_BONUS);
    }
}
