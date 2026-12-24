<?php

declare(strict_types=1);

namespace App\Building\Exception;

use App\Building\ValueObject\BuildingType;
use DomainException;

/** T-261: Das HQ und der letzte wirkende HUB bleiben stehen. */
final class BuildingNotDemolishableException extends DomainException
{
    public function __construct(BuildingType $type)
    {
        parent::__construct(sprintf(
            '%s kann nicht abgerissen werden%s.',
            $type->value,
            $type === BuildingType::HUB ? ', es ist der letzte HUB' : '',
        ));
    }
}
