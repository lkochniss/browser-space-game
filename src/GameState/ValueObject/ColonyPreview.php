<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

/**
 * T-316: Vorschau eines Kolonieflugs vor dem Start.
 */
final readonly class ColonyPreview
{
    /**
     * @param FlightPreview|null    $flight  NULL, wenn der Flug nicht starten kann
     * @param string|null           $blocker warum er nicht starten kann
     * @param list<ColonyProvision> $provisions
     */
    public function __construct(
        public ?FlightPreview $flight,
        public ?string $blocker,
        public array $provisions,
    ) {
    }
}
