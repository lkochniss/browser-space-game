<?php

declare(strict_types=1);

namespace App\Governor\ValueObject;

/** T-348: Etwas, das der Kolonie fehlt, mit den Bauten, die es beheben, der liebste zuerst. */
final readonly class GovernorWish
{
    /** @param non-empty-list<GovernorProject> $projects */
    public function __construct(
        public GovernorNeed $need,
        public array $projects,
    ) {
    }
}
