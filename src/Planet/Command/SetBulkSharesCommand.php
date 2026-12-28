<?php

declare(strict_types=1);

namespace App\Planet\Command;

use App\Common\Interface\CommandInterface;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\ValueObject\PlayerId;

/**
 * T-357: Verteilt das Schüttgutlager eines eigenen Planeten neu, alle Anteile in einem Schritt.
 *
 * @implements CommandInterface<Planet>
 */
final readonly class SetBulkSharesCommand implements CommandInterface
{
    /** @param array<string, int> $percents ResourceType-Wert => Prozent, fehlende Schüttgut-Stoffe zählen als 0, Summe 100 */
    public function __construct(
        public PlayerId $playerId,
        public PlanetId $planetId,
        public array $percents,
    ) {
    }
}
