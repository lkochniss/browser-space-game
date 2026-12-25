<?php

declare(strict_types=1);

namespace App\Planet\ValueObject;

use App\Resource\ValueObject\ResourceType;

/**
 * T-320: Eine Menge, die in das ganze Lager ihrer Art nicht passt. Mehr sammeln hilft nicht, nur ein Depot.
 */
final readonly class StorageTooSmall
{
    public function __construct(
        public ResourceType $resource,
        public int $required,
        /** So viel fasst das leere Lager der Art. */
        public int $storable,
    ) {
    }
}
