<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

/**
 * T-316: Vorschau eines Kolonieflugs vor dem Start.
 */
final readonly class ColonyPreview
{
    /**
     * @param list<FlightPreview>   $routes  T-332: Routen zur Wahl, die schnellste zuerst, leer, wenn der Flug nicht starten kann
     * @param string|null           $blocker warum er nicht starten kann
     * @param list<ColonyProvision> $provisions
     */
    public function __construct(
        public array $routes,
        public ?string $blocker,
        public array $provisions,
    ) {
    }
}
