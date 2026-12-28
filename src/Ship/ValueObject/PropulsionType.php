<?php

declare(strict_types=1);

namespace App\Ship\ValueObject;

/**
 * T-295: Die Stufen der beiden Antriebe, die jedes Schiff hat: Systemantrieb für Flüge im System,
 * Sternenantrieb für Flüge dazwischen. Es zählt die beste erforschte Stufe des Spielers, siehe
 * `DriveService`. Die Reihenfolge der Fälle ist die Rangfolge.
 */
enum PropulsionType: string
{
    case HYDROGEN = 'hydrogen';
    case ION = 'ion';
    case FUSION = 'fusion';
    case ANTIMATTER = 'antimatter';
    case HYPERDRIVE = 'hyperdrive';
    case WARP = 'warp';
    case JUMPDRIVE = 'jumpdrive';

    /** Faktor auf `ShipType::getSpeed()`. */
    public function getSpeedMultiplier(): float
    {
        return match ($this) {
            self::HYDROGEN, self::HYPERDRIVE => 1.0,
            self::ION => 1.2,
            self::WARP => 1.3,
            self::FUSION => 1.4,
            self::ANTIMATTER, self::JUMPDRIVE => 1.6,
        };
    }

    /** Sprungweite in Schritten je Sprung (T-333), 0 beim Systemantrieb. */
    public function getMaxSystemRange(): int
    {
        return match ($this) {
            self::HYDROGEN, self::ION, self::FUSION, self::ANTIMATTER => 0,
            self::HYPERDRIVE => 2,
            self::WARP => 4,
            self::JUMPDRIVE => 10,
        };
    }

    /** T-301: Faktor auf `ShipType::getRangeTicks()`, damit der Tank jedes Schiffs für die Sprungweite reicht. */
    public function getTankFactor(): float
    {
        return match ($this) {
            self::HYDROGEN, self::ION, self::FUSION, self::ANTIMATTER, self::HYPERDRIVE => 1.0,
            self::WARP => 1.5,
            self::JUMPDRIVE => 3.0,
        };
    }

    public function isFtl(): bool
    {
        return $this->getMaxSystemRange() > 0;
    }

    /** NULL: jedes Schiff hat ihn ohne Forschung. */
    public function getRequiredResearchSlug(): ?string
    {
        return match ($this) {
            self::HYDROGEN => null,
            self::ION => 'propulsion_ion',
            self::FUSION => 'propulsion_fusion',
            self::ANTIMATTER => 'propulsion_antimatter',
            self::HYPERDRIVE => 'ftl_hyperdrive',
            self::WARP => 'ftl_warp',
            self::JUMPDRIVE => 'ftl_jumpdrive',
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::HYDROGEN => 'Wasserstoff-Antrieb',
            self::ION => 'Ionen-Antrieb',
            self::FUSION => 'Fusions-Antrieb',
            self::ANTIMATTER => 'Antimaterie-Antrieb',
            self::HYPERDRIVE => 'Hyperraum-Antrieb',
            self::WARP => 'Warp-Antrieb',
            self::JUMPDRIVE => 'Sprungantrieb',
        };
    }
}
