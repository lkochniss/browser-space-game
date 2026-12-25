<?php

declare(strict_types=1);

namespace App\SolarSystem\Exception;

use App\SolarSystem\ValueObject\SolarSystemId;
use DomainException;

final class SolarSystemNotFoundException extends DomainException
{
    public function __construct(SolarSystemId $id)
    {
        parent::__construct(sprintf('Solar system "%s" not found', $id));
    }
}
