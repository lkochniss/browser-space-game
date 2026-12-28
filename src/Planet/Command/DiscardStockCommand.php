<?php

declare(strict_types=1);

namespace App\Planet\Command;

use App\Common\Interface\CommandInterface;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\ValueObject\PlayerId;
use App\Resource\ValueObject\ResourceType;

/**
 * T-357: Wirft Bestand eines eigenen Planeten ab, um Platz zu schaffen. Er ist verloren.
 *
 * @implements CommandInterface<Planet>
 */
final readonly class DiscardStockCommand implements CommandInterface
{
    public function __construct(
        public PlayerId $playerId,
        public PlanetId $planetId,
        public ResourceType $resource,
        public int $amount,
    ) {
    }
}
