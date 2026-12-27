<?php

declare(strict_types=1);

namespace App\Ship\Exception;

use DomainException;

/** T-350 */
final class InvalidJettisonAmountException extends DomainException
{
    public function __construct(public readonly int $amount)
    {
        parent::__construct(sprintf('Cannot jettison %d units', $amount));
    }
}
