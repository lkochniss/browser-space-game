<?php

declare(strict_types=1);

namespace App\Planet\Exception;

use App\Resource\ValueObject\ResourceType;
use DomainException;

/** T-357: Anteile im Schüttgutlager lassen sich nur alle zusammen setzen. */
final class BulkStorageLimitException extends DomainException
{
    public function __construct(public readonly ResourceType $resource)
    {
        parent::__construct(sprintf('%s is bulk: set all bulk shares at once', $resource->value));
    }
}
