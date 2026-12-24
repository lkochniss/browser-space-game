<?php

declare(strict_types=1);

namespace App\Fleet\Exception;

use App\Ship\ValueObject\PropulsionType;
use DomainException;

/**
 * T-295: Das Ziel liegt weiter vom letzten eigenen Planeten entfernt, als der Sternenantrieb springt.
 */
final class JumpRangeExceededException extends DomainException
{
    public function __construct(
        public readonly int $steps,
        public readonly PropulsionType $drive,
    ) {
        parent::__construct(sprintf(
            'Target is %d steps away from your last own planet, but the %s drive reaches only %d and none of your planets works as a stopover: colonize one in between or research a better drive',
            $steps,
            $drive->value,
            $drive->getMaxSystemRange(),
        ));
    }
}
