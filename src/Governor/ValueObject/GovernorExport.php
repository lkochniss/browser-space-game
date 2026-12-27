<?php

declare(strict_types=1);

namespace App\Governor\ValueObject;

use App\Planet\Model\Planet;
use App\Ship\Model\Ship;
use App\Trade\ValueObject\RouteGood;

/** T-348: Eine Handelsroute, die ein Gouverneur anlegen kann. */
final readonly class GovernorExport
{
    /** @param non-empty-list<RouteGood> $goods */
    public function __construct(
        public Ship $ship,
        public Planet $target,
        public array $goods,
    ) {
    }
}
