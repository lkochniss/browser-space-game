<?php

declare(strict_types=1);

namespace App\Ship\Command;

use App\Common\Interface\CommandInterface;
use App\Player\ValueObject\PlayerId;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;

/**
 * T-350: Wirft Fracht eines eigenen Schiffs ins All. Sie ist verloren.
 *
 * @implements CommandInterface<Ship>
 */
final readonly class JettisonCargoCommand implements CommandInterface
{
    public function __construct(
        public PlayerId $playerId,
        public ShipId $shipId,
        public ResourceType $resource,
        public int $amount,
    ) {
    }
}
