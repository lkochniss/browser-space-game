<?php

declare(strict_types=1);

namespace App\Battle\ValueObject;

use App\Crew\Model\Crew;
use App\Ship\Model\Ship;

/** T-074: Ein zerstörtes Schiff und was aus seinem Captain wurde. Nur für die Meldung nach dem Kampf. */
final readonly class BattleLoss
{
    public function __construct(
        public Ship $ship,
        public ?Crew $captain,
        public bool $captainSurvived,
    ) {
    }
}
