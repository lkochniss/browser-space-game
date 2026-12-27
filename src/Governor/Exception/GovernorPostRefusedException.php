<?php

declare(strict_types=1);

namespace App\Governor\Exception;

use App\Governor\ValueObject\GovernorPostRefusal;
use DomainException;

final class GovernorPostRefusedException extends DomainException
{
    public function __construct(public readonly GovernorPostRefusal $refusal)
    {
        parent::__construct(sprintf('Governor cannot take or leave this post: %s', $refusal->value));
    }
}
