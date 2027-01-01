<?php

declare(strict_types=1);

namespace App\Ship\Exception;

use App\Ship\ValueObject\ShuttleRefusal;
use DomainException;

/** T-397 */
final class ShuttleRefusedException extends DomainException
{
    public function __construct(public readonly ShuttleRefusal $reason)
    {
        parent::__construct(sprintf('Salvage shuttle refused: %s', $reason->name));
    }
}
