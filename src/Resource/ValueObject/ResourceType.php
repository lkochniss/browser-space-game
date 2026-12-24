<?php

declare(strict_types=1);

namespace App\Resource\ValueObject;

enum ResourceType: string
{
    case IRON_ORE = 'iron_ore';
    case COAL = 'coal';
    case COPPER_ORE = 'copper_ore';
    case SILICON = 'silicon';
    case ALUMINUM_ORE = 'aluminum_ore';
    case TITANIUM_ORE = 'titanium_ore';
    case URANIUM_ORE = 'uranium_ore';

    // T-067: 2 neue FINITE Erze als Tier-2-Inputs
    case PLASTIC_RESIN = 'plastic_resin';  // TROPICAL/OCEAN-Vorkommen, → COMPOSITE
    case TRITIUM_ORE = 'tritium_ore';      // VOLCANIC/ICE-Vorkommen, → SHIELD_MODULE

    case WATER = 'water';
    case FOOD = 'food';
    case OXYGEN = 'oxygen';

    case IRON_BAR = 'iron_bar';

    // T-067: 8 neue REFINED Tier-2-Erzeugnisse (Bars + Compounds)
    case ALUMINUM_BAR = 'aluminum_bar';
    case COPPER_BAR = 'copper_bar';
    case TITANIUM_BAR = 'titanium_bar';
    case STEEL = 'steel';
    case CHIP = 'chip';
    case COMPOSITE = 'composite';
    case HULL_PLATE = 'hull_plate';
    case SHIELD_MODULE = 'shield_module';

    // T-021: Trümmer-Cargo. Werden via Salvage aus DebrisFields geholt und
    // via RecyclingProcessor in zufällige FINITE/REFINED-Outputs konvertiert.
    case DEBRIS_LOW = 'debris_low';
    case DEBRIS_MEDIUM = 'debris_medium';
    case DEBRIS_HIGH = 'debris_high';

    public function getCategory(): ResourceCategory
    {
        return match ($this) {
            self::WATER, self::FOOD, self::OXYGEN => ResourceCategory::RENEWABLE,
            self::IRON_BAR,
            self::ALUMINUM_BAR,
            self::COPPER_BAR,
            self::TITANIUM_BAR,
            self::STEEL,
            self::CHIP,
            self::COMPOSITE,
            self::HULL_PLATE,
            self::SHIELD_MODULE => ResourceCategory::REFINED,
            self::DEBRIS_LOW, self::DEBRIS_MEDIUM, self::DEBRIS_HIGH => ResourceCategory::DEBRIS,
            default => ResourceCategory::FINITE,
        };
    }

    /**
     * T-257: Lagerart auf Planeten. Bewusst ohne `default`: ein neuer Rohstoff muss
     * zugeordnet werden. PLASTIC_RESIN ist verpackt und liegt beim Schüttgut, sonst
     * könnte seine Mine dem Trinkwasser den Platz nehmen.
     */
    public function getStorageKind(): StorageKind
    {
        return match ($this) {
            self::WATER => StorageKind::WATER_TANK,
            self::OXYGEN => StorageKind::GAS_TANK,
            self::FOOD => StorageKind::COLD_STORAGE,
            self::IRON_ORE,
            self::COAL,
            self::COPPER_ORE,
            self::SILICON,
            self::ALUMINUM_ORE,
            self::TITANIUM_ORE,
            self::URANIUM_ORE,
            self::PLASTIC_RESIN,
            self::TRITIUM_ORE,
            self::DEBRIS_LOW,
            self::DEBRIS_MEDIUM,
            self::DEBRIS_HIGH => StorageKind::BULK,
            self::IRON_BAR,
            self::ALUMINUM_BAR,
            self::COPPER_BAR,
            self::TITANIUM_BAR,
            self::STEEL,
            self::CHIP,
            self::COMPOSITE,
            self::HULL_PLATE,
            self::SHIELD_MODULE => StorageKind::WAREHOUSE,
        };
    }

    /** T-045: Anzeigename im Web. Ohne `default`: ein neuer Fall braucht einen Namen. */
    public function getLabel(): string
    {
        return match ($this) {
            self::IRON_ORE      => 'Eisenerz',
            self::COAL          => 'Kohle',
            self::COPPER_ORE    => 'Kupfererz',
            self::SILICON       => 'Silizium',
            self::ALUMINUM_ORE  => 'Aluminiumerz',
            self::TITANIUM_ORE  => 'Titanerz',
            self::URANIUM_ORE   => 'Uranerz',
            self::PLASTIC_RESIN => 'Kunstharz',
            self::TRITIUM_ORE   => 'Tritiumerz',
            self::WATER         => 'Wasser',
            self::FOOD          => 'Nahrung',
            self::OXYGEN        => 'Sauerstoff',
            self::IRON_BAR      => 'Eisenbarren',
            self::ALUMINUM_BAR  => 'Aluminiumbarren',
            self::COPPER_BAR    => 'Kupferbarren',
            self::TITANIUM_BAR  => 'Titanbarren',
            self::STEEL         => 'Stahl',
            self::CHIP          => 'Chip',
            self::COMPOSITE     => 'Verbundstoff',
            self::HULL_PLATE    => 'Rumpfplatte',
            self::SHIELD_MODULE => 'Schildmodul',
            self::DEBRIS_LOW    => 'Trümmer (gering)',
            self::DEBRIS_MEDIUM => 'Trümmer (mittel)',
            self::DEBRIS_HIGH   => 'Trümmer (hoch)',
        };
    }
}
