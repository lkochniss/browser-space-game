<?php

declare(strict_types=1);

namespace App\Planet\Exception;

use DomainException;

/** T-257: Lagergrenzen liegen zwischen 0 und 100 %. */
class InvalidStorageLimitException extends DomainException
{
    public function __construct(string|int $percent)
    {
        parent::__construct(sprintf('Lagergrenze muss zwischen 0 und 100 %% liegen, nicht "%s".', $percent));
    }
}
