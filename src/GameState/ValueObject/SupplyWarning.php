<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

use App\Resource\ValueObject\ResourceType;

/**
 * T-259: Warnung vor Mangel an einem Versorgungsgut. Mindestens einer der beiden Auslöser trifft zu.
 */
readonly class SupplyWarning
{
    public function __construct(
        public ResourceType $resource,
        /** Noch voll versorgte Ticks, `null` wenn Vorrat und Produktion lang genug reichen. */
        public ?int $ticksLeft,
        /** Die fertigen Versorger decken den Bedarf an der Wohnraum-Grenze nicht. */
        public bool $capNotCovered,
    ) {
    }
}
