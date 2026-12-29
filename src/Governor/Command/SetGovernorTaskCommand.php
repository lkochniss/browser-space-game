<?php

declare(strict_types=1);

namespace App\Governor\Command;

use App\Common\Interface\CommandInterface;
use App\Crew\ValueObject\CrewId;
use App\Governor\Model\GovernorPost;
use App\Planet\ValueObject\PlanetId;
use App\Player\ValueObject\PlayerId;
use App\Resource\ValueObject\ResourceType;

/**
 * T-349: Gibt einem Gouverneur im Amt seine Aufgabe oder ändert sie: `$perDay` von `$resource` je Spieltag nach `$targetId`.
 *
 * @implements CommandInterface<GovernorPost>
 */
readonly class SetGovernorTaskCommand implements CommandInterface
{
    public function __construct(
        public PlayerId $playerId,
        public CrewId $governorId,
        public PlanetId $targetId,
        public ResourceType $resource,
        public int $perDay,
    ) {
    }
}
