<?php

declare(strict_types=1);

namespace App\Fleet\Exception;

use App\Ship\ValueObject\PropulsionType;
use DomainException;

/**
 * T-295: Das Ziel liegt weiter entfernt, als der Sternenantrieb springt, T-333: auch in mehreren Sprüngen über andere Systeme.
 */
final class JumpRangeExceededException extends DomainException
{
    public function __construct(
        public readonly int $steps,
        public readonly PropulsionType $drive,
    ) {
        parent::__construct(sprintf(
            'Target is %d steps away, but the %s drive reaches only %d per jump and no systems in between bridge the gap: research a better drive',
            $steps,
            $drive->value,
            $drive->getMaxSystemRange(),
        ));
    }
}
