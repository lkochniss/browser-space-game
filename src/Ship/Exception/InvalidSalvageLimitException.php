<?php

declare(strict_types=1);

namespace App\Ship\Exception;

use DomainException;

/** T-405: Die Grenze einer Bergung ist keine ganze Zahl im erlaubten Bereich. */
class InvalidSalvageLimitException extends DomainException
{
    public function __construct(public readonly int $max)
    {
        parent::__construct(sprintf('Salvage limit must be between 1 and %d.', $max));
    }
}
