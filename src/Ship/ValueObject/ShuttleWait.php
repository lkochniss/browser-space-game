<?php

declare(strict_types=1);

namespace App\Ship\ValueObject;

use App\Resource\ValueObject\ResourceType;
use DomainException;

/** T-397: Den deutschen Satz liefert `RefusalText::forWaitingShuttle()`. */
final readonly class ShuttleWait
{
    /** @param list<ResourceType> $resources was nicht von Bord kann */
    public function __construct(
        public ShuttleWaitReason $reason,
        public ?DomainException $cause = null,
        public array $resources = [],
    ) {
    }
}
