<?php

declare(strict_types=1);

namespace App\Research\Command;

use App\Common\Interface\CommandInterface;
use App\Planet\ValueObject\PlanetId;
use App\Player\ValueObject\PlayerId;
use App\Research\Model\ActiveResearch;

/**
 * T-303: Forschung vormerken. Ergebnis ist die dadurch gestartete Forschung oder `null`.
 *
 * @implements CommandInterface<ActiveResearch|null>
 */
readonly class QueueResearchCommand implements CommandInterface
{
    /** @param list<PlanetId> $boosterLabPlanetIds */
    public function __construct(
        public PlayerId $playerId,
        public string $nodeSlug,
        public ?PlanetId $primaryLabPlanetId = null,
        public array $boosterLabPlanetIds = [],
    ) {
    }
}
