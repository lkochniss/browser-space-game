<?php

declare(strict_types=1);

namespace App\Governor\Exception;

use App\Governor\ValueObject\GovernorTaskRefusal;
use DomainException;

final class GovernorTaskRefusedException extends DomainException
{
    public function __construct(public readonly GovernorTaskRefusal $refusal)
    {
        parent::__construct(sprintf('Governor cannot take this task: %s', $refusal->value));
    }
}
