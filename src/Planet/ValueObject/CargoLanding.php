<?php

declare(strict_types=1);

namespace App\Planet\ValueObject;

use App\Resource\ValueObject\ResourceCategory;
use App\Resource\ValueObject\ResourceType;

/**
 * T-331: Was von entladener Fracht auf einem Planeten ankommt. Ohne Raumhafen landen nur Grundstoffe,
 * und ein Teil geht beim Eintritt in die Atmosphäre verloren.
 */
final readonly class CargoLanding
{
    /** Je 5 entladene Einheiten kommen ohne Raumhafen 4 an (80 %), in ganzen Zahlen gerechnet. */
    private const int LANDED = 4;
    private const int OF = 5;

    public const int LANDED_PERCENT = 100 * self::LANDED / self::OF;

    public function __construct(public bool $hasSpaceport)
    {
    }

    /** Vorräte und geförderte Rohstoffe landen überall, Erzeugnisse und Trümmer nur am Raumhafen. */
    public function accepts(ResourceType $type): bool
    {
        return $this->hasSpaceport
            || in_array($type->getCategory(), [ResourceCategory::RENEWABLE, ResourceCategory::FINITE], true);
    }

    /** So viel kommt an, abgerundet. Der freie Lagerplatz zählt hier nicht. */
    public function landed(ResourceType $type, int $amount): int
    {
        if (!$this->accepts($type)) {
            return 0;
        }

        return $this->hasSpaceport ? $amount : intdiv($amount * self::LANDED, self::OF);
    }

    /**
     * T-240: Fracht, die sich in Teilen entladen lässt, ohne durchs Abrunden mehr zu verlieren als am Stück:
     * ohne Raumhafen nur ganze Fünfer.
     */
    public function wholeLots(int $cargo): int
    {
        return $this->hasSpaceport ? $cargo : $cargo - $cargo % self::OF;
    }

    /** T-358: Die kleinste Menge, die `wholeLots()` übrig lässt. */
    public function smallestLot(): int
    {
        return $this->hasSpaceport ? 1 : self::OF;
    }

    /** Die kleinste Fracht, von der diese Menge ankommt. */
    public function cargoFor(int $landed): int
    {
        return $this->hasSpaceport ? $landed : intdiv($landed * self::OF + self::LANDED - 1, self::LANDED);
    }
}
