<?php

declare(strict_types=1);

namespace App\Planet\ValueObject;

use App\Building\ValueObject\BuildingType;
use App\Resource\Service\ResourceProductionConfig;
use App\Resource\ValueObject\ResourceType;

enum PlanetType: string
{
    case TERRAN = 'terran';
    case BARREN = 'barren';
    case ICE = 'ice';
    case GAS_GIANT = 'gas_giant';
    case OCEAN = 'ocean';
    case VOLCANIC = 'volcanic';
    case DESERT = 'desert';

    /**
     * Multiplier on per-capita Renewable consumption.
     * 1.0 = neutral. >1 = Malus (mehr Verbrauch). <1 = Bonus (weniger Verbrauch).
     * T-338: Sauerstoff 0.0, wo es Atemluft gibt.
     */
    public function getConsumptionMultiplier(ResourceType $resource): float
    {
        if ($resource === ResourceType::OXYGEN) {
            return $this->hasBreathableAir() ? 0.0 : 1.0;
        }

        $multipliers = match ($this) {
            self::TERRAN => [],
            self::DESERT => [
                ResourceType::WATER->value => 1.5,
                ResourceType::FOOD->value => 1.5,
            ],
            self::OCEAN => [
                ResourceType::WATER->value => 0.5,
            ],
            self::ICE => [
                ResourceType::WATER->value => 0.5,
                ResourceType::FOOD->value => 1.2,
            ],
            self::VOLCANIC => [
                ResourceType::WATER->value => 1.3,
                ResourceType::FOOD->value => 1.2,
            ],
            self::BARREN => [
                ResourceType::FOOD->value => 1.5,
            ],
            self::GAS_GIANT => [],
        };

        return $multipliers[$resource->value] ?? 1.0;
    }

    /** T-338: Ohne Atemluft verbraucht die Bevölkerung Sauerstoff. Ohne `default`: ein neuer Typ muss sich entscheiden. */
    public function hasBreathableAir(): bool
    {
        return match ($this) {
            self::TERRAN, self::OCEAN => true,
            self::DESERT, self::ICE, self::VOLCANIC, self::BARREN, self::GAS_GIANT => false,
        };
    }

    /**
     * T-338: So viel Prozent ihres Ertrags liefern Wasseraufbereitung, Agrarkuppel und Atmosphärenprozessor auf diesem
     * Planetentyp. Bewusst nirgends 0: fällt eine Handelsroute aus, soll die Kolonie nicht aussterben.
     */
    public function getSupplyPercent(ResourceType $resource): int
    {
        [$water, $food, $oxygen] = match ($this) {
            self::TERRAN, self::OCEAN => [100, 100, 100],
            self::DESERT => [25, 50, 75],
            self::ICE => [100, 25, 50],
            self::VOLCANIC => [50, 25, 50],
            self::BARREN => [50, 50, 50],
            self::GAS_GIANT => [50, 25, 100],
        };

        return match ($resource) {
            ResourceType::WATER => $water,
            ResourceType::FOOD => $food,
            ResourceType::OXYGEN => $oxygen,
            default => 100,
        };
    }

    /**
     * T-339: Erdähnliche Planeten haben von diesen Erzen nur ein Zehntel eines normalen Vorkommens.
     *
     * @return list<ResourceType>
     */
    public function getSmallDepositResources(): array
    {
        return $this === self::TERRAN
            ? [ResourceType::ALUMINUM_ORE, ResourceType::TITANIUM_ORE, ResourceType::URANIUM_ORE]
            : [];
    }

    /**
     * @return list<ResourceType> Rohstoffe, die dieser Planetentyp als normales Vorkommen hat.
     */
    private function getDepositResources(): array
    {
        return match ($this) {
            self::TERRAN => [ResourceType::IRON_ORE, ResourceType::COAL],
            self::BARREN => [ResourceType::IRON_ORE, ResourceType::COPPER_ORE],
            self::ICE => [ResourceType::SILICON, ResourceType::TRITIUM_ORE],
            self::GAS_GIANT => [],
            self::OCEAN => [ResourceType::ALUMINUM_ORE, ResourceType::PLASTIC_RESIN],
            self::VOLCANIC => [ResourceType::URANIUM_ORE, ResourceType::IRON_ORE, ResourceType::TRITIUM_ORE],
            self::DESERT => [ResourceType::SILICON, ResourceType::TITANIUM_ORE],
        };
    }

    /**
     * @return array<string, int> Map ResourceType.value → base deposit amount before size-multiplier.
     */
    public function getBaseDeposits(): array
    {
        $config = new ResourceProductionConfig();
        $result = [];
        foreach ($this->getDepositResources() as $resource) {
            $result[$resource->value] = $config->getDepositAmount($resource);
        }
        foreach ($this->getSmallDepositResources() as $resource) {
            $result[$resource->value] = $config->getSmallDepositAmount($resource);
        }

        return $result;
    }

    /**
     * @return array<string, int> Map ResourceType.value → final deposit amount, scaled by size.
     */
    public function generateDeposits(PlanetSize $size): array
    {
        $multi = $size->getDepositMultiplier();
        $result = [];
        foreach ($this->getBaseDeposits() as $resourceTypeValue => $amount) {
            $result[$resourceTypeValue] = (int) ceil($amount * $multi);
        }

        return $result;
    }

    /**
     * T-063: Mining-Production-Bonus pro ResourceType.
     * 0.0 = neutral (TERRAN), positive = boost, negative = malus.
     * Effective Multiplier = max(0, 1 + bonus × sizeFactor).
     */
    public function getMiningBonus(ResourceType $resource): float
    {
        $bonuses = match ($this) {
            self::TERRAN => [],
            self::BARREN => [
                ResourceType::IRON_ORE->value => 0.5,
                ResourceType::COPPER_ORE->value => 0.5,
            ],
            self::DESERT => [
                ResourceType::SILICON->value => 1.0,
                ResourceType::TITANIUM_ORE->value => 0.5,
            ],
            self::ICE => [
                ResourceType::SILICON->value => 0.5,
            ],
            self::VOLCANIC => [
                ResourceType::URANIUM_ORE->value => 1.0,
                ResourceType::IRON_ORE->value => 0.5,
            ],
            self::OCEAN => [
                ResourceType::ALUMINUM_ORE->value => 0.5,
            ],
            self::GAS_GIANT => [
                // alle Mining-Resourcen → -1.0 → multiplier 0 (kein Mining)
                ResourceType::IRON_ORE->value => -1.0,
                ResourceType::COAL->value => -1.0,
                ResourceType::COPPER_ORE->value => -1.0,
                ResourceType::SILICON->value => -1.0,
                ResourceType::ALUMINUM_ORE->value => -1.0,
                ResourceType::TITANIUM_ORE->value => -1.0,
                ResourceType::URANIUM_ORE->value => -1.0,
            ],
        };

        return $bonuses[$resource->value] ?? 0.0;
    }

    /**
     * T-063: Refinement-Output-Bonus. Heute überall 0 (Tuning-Punkt für später).
     */
    public function getRefinementBonus(ResourceType $resource): float
    {
        return 0.0;
    }

    /**
     * T-063: Pop-Growth-Bonus auf Logistic-Wachstumsrate.
     * Multipliziert in `PopulationConsumptionProcessor` mit base-rate.
     */
    public function getPopGrowthBonus(): float
    {
        return match ($this) {
            self::TERRAN => 0.2,
            self::OCEAN => 0.1,
            self::BARREN => -0.1,
            self::VOLCANIC => -0.1,
            self::DESERT => -0.2,
            self::ICE => -0.3,
            self::GAS_GIANT => -0.5,
        };
    }

    /**
     * T-063: Construction-Speed-Bonus pro BuildingType.
     * Positive Werte = schneller Bau (Duration sinkt).
     */
    public function getConstructionSpeedBonus(BuildingType $building): float
    {
        if ($this === self::BARREN) {
            $isMine = match ($building) {
                BuildingType::IRON_MINE,
                BuildingType::COAL_MINE,
                BuildingType::COPPER_MINE,
                BuildingType::SILICON_MINE,
                BuildingType::ALUMINUM_MINE,
                BuildingType::TITANIUM_MINE,
                BuildingType::URANIUM_MINE => true,
                default => false,
            };
            return $isMine ? 0.2 : 0.0;
        }

        return 0.0;
    }

    /** T-045: Anzeigename im Web. Ohne `default`: ein neuer Fall braucht einen Namen. */
    public function getLabel(): string
    {
        return match ($this) {
            self::TERRAN    => 'Erdähnlich',
            self::BARREN    => 'Karg',
            self::ICE       => 'Eiswelt',
            self::GAS_GIANT => 'Gasriese',
            self::OCEAN     => 'Ozeanwelt',
            self::VOLCANIC  => 'Vulkanwelt',
            self::DESERT    => 'Wüstenwelt',
        };
    }
}
