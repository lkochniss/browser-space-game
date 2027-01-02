<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

use App\Ship\ValueObject\SalvagePreview;

/**
 * T-204: Bergung eines fertigen Bergungsschiffs an einem eigenen Planeten.
 */
final readonly class SalvageStatus
{
    /**
     * @param string|null        $target  Feld, das gerade abgebaut wird, NULL wenn das Schiff nicht birgt
     * @param list<SalvageField> $choices Felder zur Wahl, leer beim Bergen oder mit Sperrgrund
     * @param string|null        $blocker warum sich keine Bergung starten lässt
     * @param array<string, SalvagePreview> $previews T-405: `Feld:Rohstoff` => Höchstbelegung, je Wahl
     * @param string|null        $limit   T-405: Grenze der laufenden Bergung
     */
    public function __construct(
        public ?string $target,
        public array $choices = [],
        public ?string $blocker = null,
        public array $previews = [],
        public ?string $limit = null,
    ) {
    }
}
