<?php

declare(strict_types=1);

namespace App\Governor\ValueObject;

use App\Resource\ValueObject\ResourceType;
use DomainException;

/** T-348: Ein Vorhaben, das ein Gouverneur gerade nicht beginnen kann, und warum. */
final readonly class GovernorBlocker
{
    /**
     * @param int $required Bestand, den er dafür braucht
     * @param int $limit    vorhandener Bestand, bei STORAGE_TOO_SMALL was ins Lager passt
     */
    public function __construct(
        public GovernorNeed $need,
        public GovernorBlockerReason $reason,
        public ?GovernorProject $project = null,
        public ?ResourceType $resource = null,
        public int $required = 0,
        public int $limit = 0,
        public ?DomainException $cause = null,
    ) {
    }
}
