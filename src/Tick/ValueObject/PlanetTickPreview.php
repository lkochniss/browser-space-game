<?php

declare(strict_types=1);

namespace App\Tick\ValueObject;

use App\Resource\ValueObject\ProductionPause;
use App\Resource\ValueObject\ResourceType;

/** T-310: Was der nächste Tick an den Beständen eines Planeten ändert. */
final readonly class PlanetTickPreview
{
    /**
     * @param array<string, int>             $changes ResourceType-Wert => Änderung, ohne Eintrag 0
     * @param array<string, ProductionPause> $pauses  ResourceType-Wert => Grund, warum weniger erzeugt wird
     */
    public function __construct(
        private array $changes,
        private array $pauses,
    ) {
    }

    public function changeOf(ResourceType $type): int
    {
        return $this->changes[$type->value] ?? 0;
    }

    public function pauseOf(ResourceType $type): ?ProductionPause
    {
        return $this->pauses[$type->value] ?? null;
    }
}
