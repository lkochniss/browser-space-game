<?php

declare(strict_types=1);

namespace App\Trade\ValueObject;

use App\Planet\Model\Planet;
use App\Resource\ValueObject\ResourceType;
use DomainException;

/** T-341: Wartegrund mit den Daten für seinen Satz. */
final readonly class TradeRouteWait
{
    /**
     * @param Planet|null        $planet    wohin die Flotte muss (FLEET_AWAY)
     * @param RouteLoad|null     $load      die Hinfracht, wie sie jetzt wäre
     * @param list<ResourceType> $resources Fracht, die an Bord bleiben muss (UNLOAD_*)
     */
    public function __construct(
        public TradeRouteWaitReason $reason,
        public ?DomainException $cause = null,
        public ?Planet $planet = null,
        public ?RouteLoad $load = null,
        public array $resources = [],
    ) {
    }
}
