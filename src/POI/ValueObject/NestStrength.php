<?php

declare(strict_types=1);

namespace App\POI\ValueObject;

use App\Resource\ValueObject\ResourceType;

/** T-074: Werte eines Piratennests. Schwache liegen im Startcluster, starke in den Außenclustern. */
enum NestStrength: string
{
    case WEAK = 'weak';
    case STRONG = 'strong';

    public function getHull(): int
    {
        return match ($this) {
            self::WEAK => 1500,
            self::STRONG => 12000,
        };
    }

    /** Schaden je Runde, verteilt auf die Schiffe des Angreifers. */
    public function getDamage(): int
    {
        return match ($this) {
            self::WEAK => 60,
            self::STRONG => 800,
        };
    }

    /** @return array<string, int> ResourceType-Wert => Menge im Trümmerfeld nach einem Sieg */
    public function getLoot(): array
    {
        return match ($this) {
            self::WEAK => [ResourceType::IRON_BAR->value => 300, ResourceType::STEEL->value => 100],
            self::STRONG => [ResourceType::IRON_BAR->value => 3000, ResourceType::STEEL->value => 1500],
        };
    }

    /** @return array<string, int> T-396: Schrott, der nach einem Sieg zusätzlich zur Beute im Feld liegt */
    public function getScrap(): array
    {
        return match ($this) {
            self::WEAK => [ResourceType::DEBRIS_LOW->value => 30, ResourceType::DEBRIS_MEDIUM->value => 5],
            self::STRONG => [ResourceType::DEBRIS_LOW->value => 200, ResourceType::DEBRIS_MEDIUM->value => 100, ResourceType::DEBRIS_HIGH->value => 40],
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::WEAK => 'schwach',
            self::STRONG => 'stark',
        };
    }
}
