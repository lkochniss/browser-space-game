<?php

declare(strict_types=1);

namespace App\Ship\Exception;

use App\Ship\ValueObject\ShipType;
use DomainException;

/** T-397 */
final class ShipTypeResearchNotMetException extends DomainException
{
    public function __construct(public readonly ShipType $type, public readonly string $requiredSlug)
    {
        parent::__construct(sprintf('Building %s requires research "%s" Lvl 1+', $type->value, $requiredSlug));
    }
}
