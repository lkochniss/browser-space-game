<?php

declare(strict_types=1);

namespace App\Ship\ValueObject;

/**
 * T-012 Foundation. T-014 (Kolo), T-015 (Transport), T-016 (Bergung) und
 * T-102 (Combat-Klassen) erweitern dieses Enum.
 */
enum ShipType: string
{
    case GENERIC = 'generic';
    case COLONY_SHIP = 'colony_ship';

    case TRANSPORT_SMALL = 'transport_small';
    case TRANSPORT_MEDIUM = 'transport_medium';
    case TRANSPORT_LARGE = 'transport_large';

    case SALVAGE = 'salvage';
    /** T-397 */
    case SALVAGE_LARGE = 'salvage_large';

    public function getLabel(): string
    {
        return match ($this) {
            self::GENERIC => 'Standardschiff',
            self::COLONY_SHIP => 'Kolonieschiff',
            self::TRANSPORT_SMALL => 'Kleiner Transporter',
            self::TRANSPORT_MEDIUM => 'Mittlerer Transporter',
            self::TRANSPORT_LARGE => 'Großer Transporter',
            self::SALVAGE => 'Bergungsschiff',
            self::SALVAGE_LARGE => 'Großes Bergungsschiff',
        };
    }

    public function isTransport(): bool
    {
        return match ($this) {
            self::TRANSPORT_SMALL,
            self::TRANSPORT_MEDIUM,
            self::TRANSPORT_LARGE => true,
            default => false,
        };
    }

    public function isSalvage(): bool
    {
        return $this === self::SALVAGE || $this === self::SALVAGE_LARGE;
    }

    /** T-397: Forschung, ohne die keine Raumwerft dieses Schiff baut. */
    public function getRequiredResearchSlug(): ?string
    {
        return $this === self::SALVAGE_LARGE ? 'heavy_salvage' : null;
    }

    /**
     * T-017: Travel-Speed-Multiplier pro Schiffsklasse. Höher = schneller.
     * Fleet-Speed = min(getSpeed) aller Schiffe (langsamstes Schiff bestimmt).
     *
     * Werte sind Foundation-Tuning. T-026 Antriebs-Tech bringt später Boni.
     */
    public function getSpeed(): float
    {
        return match ($this) {
            self::GENERIC => 1.0,
            self::COLONY_SHIP => 0.7,        // träge wegen Settler-Cargo
            self::TRANSPORT_SMALL => 1.2,    // klein + schnell
            self::TRANSPORT_MEDIUM => 0.9,
            self::TRANSPORT_LARGE => 0.6,    // Heavy-Hauler
            self::SALVAGE, self::SALVAGE_LARGE => 0.8,            // mittelträge wegen Bergungs-Equipment
        };
    }

    /**
     * T-287: Tankgröße je Wasser, Nahrung und Sauerstoff. Beim Bergen reicht sie so viele Ticks, im Flug ist ein Tick
     * teurer (T-333, `FleetMovementConfig::SECONDS_PER_SUPPLY`). Mit Warp und Sprungantrieb mehr (T-301): `Drives::tankTicks()`.
     */
    public function getRangeTicks(): int
    {
        return match ($this) {
            // T-293: 96 reichen mit ihrem Tempo nicht für 2 Schritte hin und zurück (108 und 120)
            self::TRANSPORT_MEDIUM, self::SALVAGE, self::SALVAGE_LARGE => 144,
            self::TRANSPORT_LARGE => 192,
            // T-333: 2 Schritte samt den Wegen zu und von den Rändern, bei der innersten Umlaufbahn an beiden Enden 115
            self::COLONY_SHIP => 120,
            default => 96,
        };
    }

    /**
     * T-016 Salvage-Rate (Resource-Units pro Minute) bei aktivem Salvage-Action.
     * Nur Bergungsschiffe können salvagen — andere returnen 0.
     *
     * Foundation-Wert: 50 Units/min = 3000/h. T-127 Mining/Industrie-Branch
     * kann später Rate-Boni bringen.
     */
    public function getSalvageRatePerMinute(): int
    {
        return match ($this) {
            self::SALVAGE, self::SALVAGE_LARGE => 50,
            default => 0,
        };
    }

    /**
     * T-104a / T-102 Captain-Permadeath-Roll: bei Schiff-Verlust hat der Captain
     * `X%`-Chance, in einer Escape-Pod zu überleben. Foundation = 0 für alle
     * existing ShipTypes (Cargo/Salvage/Generic). T-102 ShipClasses füllen
     * Werte je Combat-Klasse (Frigate 30 ... Battleship 80).
     */
    public function getEscapePodSurvivalChance(): int
    {
        return 0;
    }
}
