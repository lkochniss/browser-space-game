<?php

declare(strict_types=1);

namespace App\Planet\Exception;

use DomainException;

/** T-357: Abwerfen lässt sich nur eine Menge ab 1. */
final class InvalidDiscardAmountException extends DomainException
{
    public function __construct(int $amount)
    {
        parent::__construct(sprintf('Cannot discard %d units', $amount));
    }
}
