<?php

declare(strict_types=1);

namespace App\Ship\ValueObject;

use App\Common\ValueObject\Rounding;
use App\Resource\ValueObject\ResourceType;

/** T-405: Was eine Bergung höchstens im Lager des Entladeplaneten belegt. Mengen sind Einheiten Fracht. */
final readonly class SalvagePreview
{
    /**
     * @param int  $units      höchstens geborgen: Feldinhalt, begrenzt durch Laderaum und Grenze
     * @param int  $aboard     davon schon an Bord, will auch ins Lager
     * @param int  $room       so viel Fracht lässt sich am Entladeplaneten entladen
     * @param int  $freeVolume freier Lagerplatz für diesen Stoff in m³, bei Schüttgut bis zu seinem Anteil
     * @param bool $landable   false: ohne Raumhafen kommt dieser Stoff nicht an
     */
    public function __construct(
        public ResourceType $resource,
        public string $planetName,
        public int $units,
        public float $volumePerUnit,
        public int $freeVolume,
        public int $aboard,
        public int $room,
        public bool $landable,
        public int $ratePerMinute,
    ) {
    }

    /** Höchstbelegung in m³. */
    public function volume(): int
    {
        return (int) Rounding::ceil($this->units * $this->volumePerUnit);
    }

    /** So viele Einheiten finden keinen Platz. */
    public function missing(): int
    {
        return max(0, $this->aboard + $this->units - $this->room);
    }

    /** Vorschlag für die Mengengrenze: so viel, wie derzeit ins Lager passt. */
    public function suggestion(): int
    {
        return max(0, $this->room - $this->aboard);
    }

    public function summary(): string
    {
        return sprintf(
            'Belegt höchstens %d m³, frei auf %s: %d m³.',
            $this->volume(),
            $this->planetName,
            $this->freeVolume,
        );
    }

    /** @return array{string, string} Text vor und nach der fehlenden Menge */
    public function warningParts(): array
    {
        return $this->landable
            ? [sprintf('Warnung: Auf %s fehlt Lagerplatz für ', $this->planetName), sprintf(' %s.', $this->resource->getLabel())]
            : [sprintf('Warnung: Auf %s fehlt ein Raumhafen, nicht entladen lassen sich ', $this->planetName), sprintf(' %s.', $this->resource->getLabel())];
    }

    public function warning(): ?string
    {
        $missing = $this->missing();

        return $missing === 0 ? null : implode((string) $missing, $this->warningParts());
    }
}
