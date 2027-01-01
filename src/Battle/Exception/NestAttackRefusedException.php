<?php

declare(strict_types=1);

namespace App\Battle\Exception;

use App\Battle\ValueObject\NestAttackRefusal;
use DomainException;

final class NestAttackRefusedException extends DomainException
{
    public function __construct(public readonly NestAttackRefusal $refusal)
    {
        parent::__construct(sprintf('Nest attack refused: %s', $refusal->value));
    }
}
