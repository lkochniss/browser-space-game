<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

/** T-397: Auswahl für einen neuen Pendelauftrag. */
final readonly class ShuttleOptions
{
    /**
     * @param array<string, string> $ships   Schiffs-ID => Name
     * @param array<string, string> $fields  POI-ID => Name mit Inhalt
     * @param array<string, string> $targets Planeten-ID => Name
     */
    public function __construct(public array $ships, public array $fields, public array $targets)
    {
    }

    /** Warum sich gerade kein Auftrag geben lässt, NULL: es geht. */
    public function getBlocker(): ?string
    {
        return match (true) {
            $this->ships === [] => 'Kein freies Bergungsschiff liegt an einem Planeten.',
            $this->fields === [] => 'In deinen erkundeten Systemen gibt es nichts zu bergen (Asteroiden- oder Trümmerfeld).',
            default => null,
        };
    }
}
