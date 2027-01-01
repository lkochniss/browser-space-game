<?php

declare(strict_types=1);

namespace App\Building\ValueObject;

use App\Building\Exception\InvalidStorageKindException;
use App\Resource\ValueObject\StorageKind;

enum BuildingType: string
{
    case IRON_MINE = 'iron_mine';
    case COAL_MINE = 'coal_mine';
    case COPPER_MINE = 'copper_mine';
    case SILICON_MINE = 'silicon_mine';
    case ALUMINUM_MINE = 'aluminum_mine';
    case TITANIUM_MINE = 'titanium_mine';
    case URANIUM_MINE = 'uranium_mine';

    // T-172: HQ ist die zentrale Planet-Verwaltung — strikt-unique, gibt Pop-Cap-
    // Foundation + Slot-Bonus (PlanetSize-abhängig, capped) + Trade-Output-Hook.
    // Wird beim ClaimStartPlanet automatisch als L1 errichtet.
    // T-364: HQ vergrößert je Stufe das Schüttgutlager.
    case HQ = 'hq';

    // T-172: HUB ist Wohnsiedlung — non-unique, multi-instance Pop-Cap-Booster
    // ohne Storage-Beitrag.
    case HUB = 'hub';

    case IRON_SMELTER = 'iron_smelter';

    case SHIPYARD = 'shipyard';

    case PROBE_LAB = 'probe_lab';

    // T-021: Recycling-Plant. Verarbeitet DEBRIS_* Cargo zu zufälligen FINITE/REFINED-Outputs.
    case RECYCLING_PLANT = 'recycling_plant';

    // T-018: Teleskop. Deckt pro Tick `level` zufällige unbekannte SolarSystems
    // für den Player auf (TelescopeDiscoveryProcessor).
    case TELESCOPE = 'telescope';

    // T-025: Research-Lab. Voraussetzung für Forschung; höheres Lab-Level
    // reduziert Forschungs-Dauer multiplikativ (1.18^(level-1)). T-069
    // erweitert um Tier-Gates für höhere Tech-Tiers.
    case RESEARCH_LAB = 'research_lab';

    // T-257: Depot (vorher Lagerhaus, T-177). Non-unique; jede Stufe vergrößert die
    // beim Bau bzw. Ausbau gewählte Lagerart um DEPOT_VOLUME_PER_LEVEL.
    case DEPOT = 'depot';

    // T-097a: Renewable-Producer. Tier-0, ohne sie kein Pop-Survival.
    case WATER_RECLAIMER = 'water_reclaimer';
    case AGRI_DOME = 'agri_dome';
    case ATMOSPHERIC_PROCESSOR = 'atmospheric_processor';

    // T-064b → T-172 rename: Lokaler Bauzeit-Boost. Unique pro Planet, Tier-1.
    case CONSTRUCTION_YARD = 'construction_yard';

    // T-070 Pop-QoL-Buildings: Quality-of-Life-Strukturen für Pop. Alle
    // strikt-unique pro Planet, Slot-1.
    case HOSPITAL = 'hospital';
    case CULTURAL_CENTER = 'cultural_center';
    case TEMPLE = 'temple';

    // T-067 Tier-2 Erzeugnis-Tree:
    //  - 2 neue Mines für FINITE Erze (PLASTIC_RESIN, TRITIUM_ORE)
    //  - 8 Refineries: 3 Bar (Aluminum/Copper/Titanium) + 5 Compounds (Steel/Chip/Composite/Hull/Shield)
    case PLASTIC_RESIN_MINE = 'plastic_resin_mine';
    case TRITIUM_MINE = 'tritium_mine';

    case ALUMINUM_REFINERY = 'aluminum_refinery';
    case COPPER_REFINERY = 'copper_refinery';
    case TITANIUM_REFINERY = 'titanium_refinery';
    case STEEL_SMELTER = 'steel_smelter';
    case CHIP_FAB = 'chip_fab';
    case COMPOSITE_PLANT = 'composite_plant';
    case HULL_FOUNDRY = 'hull_foundry';
    case SHIELD_ASSEMBLER = 'shield_assembler';

    // T-104a Crew-Foundation:
    //  - ACADEMY trainiert Crew (Captains, später Engineer/Diplomat via T-104c)
    //  - OFFICER_QUARTERS bietet Wohnraum-Cap (max 5 Crew/Level pro Instance)
    // Beide non-unique, Slot-Size 2 (heavy-Infrastructure).
    case ACADEMY = 'academy';
    case OFFICER_QUARTERS = 'officer_quarters';

    // T-068 Defense-Buildings (Planet-Defense gegen NPC/Pirate-Angriffe).
    // PLANETARY_SHIELD + SENSOR_ARRAY = strikt-unique (Slot-Size 2);
    // DEFENSE_TURRET + AA_BATTERY = non-unique (Slot-Size 1).
    case PLANETARY_SHIELD = 'planetary_shield';
    case DEFENSE_TURRET = 'defense_turret';
    case SENSOR_ARRAY = 'sensor_array';
    case AA_BATTERY = 'aa_battery';

    // T-331: Raumhafen. Ohne ihn landen nur Grundstoffe, mit Verlust (`CargoLanding`). Die Heimat braucht keinen.
    case SPACEPORT = 'spaceport';

    // T-340: Macht eine Kolonie zur Industriewelt: Raffinerien verarbeiten mehr, Minen gehen dort nicht.
    case INDUSTRIAL_COMPLEX = 'industrial_complex';

    /** T-257: 1.000 m³ auf 2 Bauplätzen, je Bauplatz so viel wie das frühere Lagerhaus. */
    public const DEPOT_VOLUME_PER_LEVEL = 1000;

    /**
     * T-364: Kleinstes Vielfaches von 250 m³, mit dem jedes Grundgebäude (HQ, Versorger, Minen, Eisenhütte) bis Stufe 4 mit der
     * Startaufteilung ins Lager passt. Am engsten: 338 Kohle (Eisenhütte Stufe 4) bei 8 % auf der Heimat.
     */
    private const HQ_BULK_VOLUME_PER_LEVEL = 2500;

    public function getPopulationCapBonusPerLevel(): int
    {
        return match ($this) {
            self::HQ => 25,
            self::HUB => 100,
            self::HOSPITAL => 20,
            default => 0,
        };
    }

    /**
     * T-171: Strikt-unique Buildings — max 1 Instanz pro Planet, Folge-Build wirft
     * `BuildingAlreadyExistsException`. Spieler nutzt Upgrade um Level zu steigern.
     */
    public function isUnique(): bool
    {
        return match ($this) {
            self::HQ,
            self::RESEARCH_LAB,
            self::SHIPYARD,
            self::PROBE_LAB,
            self::RECYCLING_PLANT,
            self::TELESCOPE,
            self::CONSTRUCTION_YARD,
            self::HOSPITAL,
            self::CULTURAL_CENTER,
            self::TEMPLE,
            self::PLANETARY_SHIELD,
            self::SENSOR_ARRAY,
            self::SPACEPORT,
            self::INDUSTRIAL_COMPLEX => true,
            default => false,
        };
    }

    /** T-331: Höchste Stufe, `null` = ohne Grenze. */
    public function getMaxLevel(): ?int
    {
        return match ($this) {
            self::SPACEPORT => 1,
            self::INDUSTRIAL_COMPLEX => 4,
            default => null,
        };
    }

    public function isMaxLevel(int $level): bool
    {
        return $this->getMaxLevel() !== null && $level >= $this->getMaxLevel();
    }

    /** T-340: Fördert aus einem Vorkommen. */
    public function isMine(): bool
    {
        return match ($this) {
            self::IRON_MINE,
            self::COAL_MINE,
            self::COPPER_MINE,
            self::SILICON_MINE,
            self::ALUMINUM_MINE,
            self::TITANIUM_MINE,
            self::URANIUM_MINE,
            self::PLASTIC_RESIN_MINE,
            self::TRITIUM_MINE => true,
            default => false,
        };
    }

    public function getSlotSize(): int
    {
        return match ($this) {
            self::INDUSTRIAL_COMPLEX => 6,
            self::HQ,
            self::RESEARCH_LAB,
            self::SHIPYARD => 3,
            self::PROBE_LAB,
            self::RECYCLING_PLANT,
            self::TELESCOPE,
            self::CONSTRUCTION_YARD,
            self::ACADEMY,
            self::OFFICER_QUARTERS,
            self::DEPOT,
            self::PLANETARY_SHIELD,
            self::SENSOR_ARRAY,
            self::SPACEPORT => 2,
            default => 1,
        };
    }

    /** T-345: Strom und Versorger. Sie laufen auch unbesetzt voll und lassen sich deshalb ohne freie Einwohner bauen. */
    public function keepsAlive(): bool
    {
        return match ($this) {
            self::HUB, self::WATER_RECLAIMER, self::AGRI_DOME, self::ATMOSPHERIC_PROCESSOR => true,
            default => false,
        };
    }

    /**
     * T-065 Power-Production pro Building (gegeben Level).
     * Foundation: nur HUB ist Bootstrap-Producer (`50 + 25 × level` pro Instance).
     * T-071 erweitert um dedizierte Power-Plants (Solar/Fusion/Antimatter).
     */
    public function getPowerProduction(int $level): int
    {
        return match ($this) {
            self::HUB => 50 + 25 * $level,
            default => 0,
        };
    }

    /**
     * T-065 Power-Consumption pro Building (gegeben Level). Werte laut
     * Decision-Tabelle T-065 (Q2 sanft). Tuning-Knob für späteres Balancing.
     */
    public function getPowerConsumption(int $level): int
    {
        return match ($this) {
            self::HQ,
            self::HUB,
            self::DEPOT,
            self::WATER_RECLAIMER,
            self::AGRI_DOME,
            self::ATMOSPHERIC_PROCESSOR => 1 * $level,
            self::IRON_MINE,
            self::COAL_MINE,
            self::COPPER_MINE,
            self::SILICON_MINE,
            self::ALUMINUM_MINE,
            self::TITANIUM_MINE,
            self::URANIUM_MINE,
            self::PLASTIC_RESIN_MINE,
            self::TRITIUM_MINE => 3 * $level,
            self::HOSPITAL,
            self::CULTURAL_CENTER,
            self::TEMPLE => 5 * $level,
            self::RECYCLING_PLANT => 6 * $level,
            self::IRON_SMELTER,
            self::ALUMINUM_REFINERY,
            self::COPPER_REFINERY,
            self::TITANIUM_REFINERY,
            self::STEEL_SMELTER,
            self::CHIP_FAB,
            self::COMPOSITE_PLANT,
            self::HULL_FOUNDRY,
            self::SHIELD_ASSEMBLER,
            self::CONSTRUCTION_YARD => 8 * $level,
            self::RESEARCH_LAB,
            self::PROBE_LAB,
            self::TELESCOPE => 10 * $level,
            self::SHIPYARD => 15 * $level,
            // T-068 Defense — heavy-Consumer (Late-Game-Bottleneck).
            self::PLANETARY_SHIELD => 100 * $level,
            self::AA_BATTERY => 40 * $level,
            self::DEFENSE_TURRET => 30 * $level,
            self::SENSOR_ARRAY => 20 * $level,
            default => 0,
        };
    }

    /**
     * T-068 Defense-Buildings haben HP. Max-HP skaliert linear mit Level.
     * Non-Defense-Types liefern 0 (kein HP-Tracking nötig).
     */
    public function getMaxHpPerLevel(): int
    {
        return match ($this) {
            self::PLANETARY_SHIELD => 100,
            self::DEFENSE_TURRET => 200,
            self::SENSOR_ARRAY => 100,
            self::AA_BATTERY => 150,
            default => 0,
        };
    }

    /**
     * T-068 PLANETARY_SHIELD-Stat: zusätzliche Shield-HP pro Level zur
     * Planet-Defense (über `Planet::getDefenseStats`).
     */
    public function getDefenseShieldHpPerLevel(): int
    {
        return $this === self::PLANETARY_SHIELD ? 5000 : 0;
    }

    /** T-068 Turret-Damage pro Level. */
    public function getDefenseTurretDamagePerLevel(): int
    {
        return $this === self::DEFENSE_TURRET ? 500 : 0;
    }

    /** T-068 AA-Damage pro Level. */
    public function getDefenseAaDamagePerLevel(): int
    {
        return $this === self::AA_BATTERY ? 300 : 0;
    }

    /** T-068 Sensor-Range (Systeme) pro Level. */
    public function getSensorRangePerLevel(): int
    {
        return $this === self::SENSOR_ARRAY ? 1 : 0;
    }

    public function isDefenseBuilding(): bool
    {
        return match ($this) {
            self::PLANETARY_SHIELD,
            self::DEFENSE_TURRET,
            self::SENSOR_ARRAY,
            self::AA_BATTERY => true,
            default => false,
        };
    }

    /**
     * T-257: Fester Lagerbeitrag je Stufe in m³, nur für die Art, die das Gebäude selbst
     * füllt. Das Depot steht nicht hier: seine Art wird je Stufe gewählt
     * (`Building::getStorageVolume()`).
     */
    public function getStorageContribution(StorageKind $kind): int
    {
        [$ownKind, $volume] = match ($this) {
            self::HQ => [StorageKind::BULK, self::HQ_BULK_VOLUME_PER_LEVEL],
            self::IRON_MINE,
            self::COAL_MINE,
            self::COPPER_MINE,
            self::SILICON_MINE,
            self::ALUMINUM_MINE,
            self::TITANIUM_MINE,
            self::URANIUM_MINE,
            self::PLASTIC_RESIN_MINE,
            self::TRITIUM_MINE => [StorageKind::BULK, 50],
            self::RECYCLING_PLANT => [StorageKind::BULK, 100],
            self::IRON_SMELTER,
            self::ALUMINUM_REFINERY,
            self::COPPER_REFINERY,
            self::TITANIUM_REFINERY,
            self::STEEL_SMELTER,
            self::CHIP_FAB,
            self::COMPOSITE_PLANT,
            self::HULL_FOUNDRY,
            self::SHIELD_ASSEMBLER => [StorageKind::WAREHOUSE, 50],
            default => [null, 0],
        };

        return $ownKind === $kind ? $volume : 0;
    }

    /**
     * T-257: Das Depot braucht bei Bau und Ausbau eine Lagerart, alle anderen Gebäude keine.
     *
     * @throws InvalidStorageKindException
     */
    public function assertStorageKind(?StorageKind $kind): void
    {
        if ($this === self::DEPOT && $kind === null) {
            throw InvalidStorageKindException::missing($this);
        }
        if ($this !== self::DEPOT && $kind !== null) {
            throw InvalidStorageKindException::notSupported($this);
        }
    }

    /** T-362: Tempel und Verteidigung bewirken noch nichts, im Spiel greift nichts einen Planeten an. */
    public function hasEffect(): bool
    {
        return $this !== self::TEMPLE && !$this->isDefenseBuilding();
    }

    /** T-362: Ein Satz zur Wirkung für Konsole und Web. Ohne `default`: ein neuer Fall braucht einen Satz. */
    public function getDescription(): string
    {
        return match ($this) {
            self::IRON_MINE             => 'Fördert Eisenerz aus einem Vorkommen auf dem Planeten.',
            self::COAL_MINE             => 'Fördert Kohle aus einem Vorkommen auf dem Planeten.',
            self::COPPER_MINE           => 'Fördert Kupfererz aus einem Vorkommen auf dem Planeten.',
            self::SILICON_MINE          => 'Fördert Silizium aus einem Vorkommen auf dem Planeten.',
            self::ALUMINUM_MINE         => 'Fördert Aluminiumerz aus einem Vorkommen auf dem Planeten.',
            self::TITANIUM_MINE         => 'Fördert Titanerz aus einem Vorkommen auf dem Planeten.',
            self::URANIUM_MINE          => 'Fördert Uranerz aus einem Vorkommen auf dem Planeten.',
            self::PLASTIC_RESIN_MINE    => 'Fördert Kunstharz und geht nur mit Vorkommen auf dem Planeten.',
            self::TRITIUM_MINE          => 'Fördert Tritium und geht nur mit Vorkommen auf dem Planeten.',
            self::HQ                    => 'Bringt Wohnraum, Schüttgutlager und Bauplätze und auf hohen Stufen schnelleres Bauen.',
            self::HUB                   => 'Erzeugt Strom und bietet Wohnraum.',
            self::IRON_SMELTER          => 'Verarbeitet Eisenerz und Kohle zu Eisenbarren.',
            self::SHIPYARD              => 'Baut Raumschiffe.',
            self::PROBE_LAB             => 'Baut Sonden, mit denen du Systeme erkundest.',
            self::RECYCLING_PLANT       => 'Verwertet Trümmer auf dem Planeten zu Rohstoffen.',
            self::TELESCOPE             => 'Deckt nach und nach unbekannte Sonnensysteme auf.',
            self::RESEARCH_LAB          => 'Ermöglicht Forschung, höhere Stufen forschen schneller.',
            self::DEPOT                 => 'Vergrößert das Lager der gewählten Art.',
            self::WATER_RECLAIMER       => 'Gewinnt Wasser für die Bevölkerung.',
            self::AGRI_DOME             => 'Erzeugt Nahrung für die Bevölkerung.',
            self::ATMOSPHERIC_PROCESSOR => 'Erzeugt Sauerstoff.',
            self::CONSTRUCTION_YARD     => 'Verkürzt die Bauzeiten auf diesem Planeten.',
            self::HOSPITAL              => 'Bietet zusätzlichen Wohnraum.',
            self::CULTURAL_CENTER       => 'Erhöht Förderung und Verarbeitung auf diesem Planeten.',
            self::TEMPLE                => 'Hat noch keine Wirkung und ist deshalb gesperrt.',
            self::ALUMINUM_REFINERY     => 'Verarbeitet Aluminiumerz und Kohle zu Aluminiumbarren.',
            self::COPPER_REFINERY       => 'Verarbeitet Kupfererz und Kohle zu Kupferbarren.',
            self::TITANIUM_REFINERY     => 'Verarbeitet Titanerz und Kohle zu Titanbarren.',
            self::STEEL_SMELTER         => 'Verarbeitet Eisenbarren und Kohle zu Stahl.',
            self::CHIP_FAB              => 'Fertigt Chips aus Kupferbarren und Silizium.',
            self::COMPOSITE_PLANT       => 'Fertigt Verbundstoff aus Aluminiumbarren und Kunstharz.',
            self::HULL_FOUNDRY          => 'Fertigt Rumpfplatten aus Stahl und Verbundstoff.',
            self::SHIELD_ASSEMBLER      => 'Fertigt Schildmodule aus Chips und Tritium.',
            self::ACADEMY               => 'Bildet Captains und Gouverneure aus.',
            self::OFFICER_QUARTERS      => 'Bietet Plätze für Captains und Gouverneure.',
            self::PLANETARY_SHIELD      => 'Hat noch keine Wirkung und ist deshalb gesperrt.',
            self::DEFENSE_TURRET        => 'Hat noch keine Wirkung und ist deshalb gesperrt.',
            self::SENSOR_ARRAY          => 'Hat noch keine Wirkung und ist deshalb gesperrt.',
            self::AA_BATTERY            => 'Hat noch keine Wirkung und ist deshalb gesperrt.',
            self::SPACEPORT             => 'Lässt Fracht ohne Verlust landen.',
            self::INDUSTRIAL_COMPLEX    => 'Lässt alle Raffinerien mehr verarbeiten, Minen gibt es daneben nicht.',
        };
    }

    /** T-045: Anzeigename im Web. Ohne `default`: ein neuer Fall braucht einen Namen. */
    public function getLabel(): string
    {
        return match ($this) {
            self::IRON_MINE             => 'Eisenmine',
            self::COAL_MINE             => 'Kohlemine',
            self::COPPER_MINE           => 'Kupfermine',
            self::SILICON_MINE          => 'Siliziummine',
            self::ALUMINUM_MINE         => 'Aluminiummine',
            self::TITANIUM_MINE         => 'Titanmine',
            self::URANIUM_MINE          => 'Uranmine',
            self::HQ                    => 'Hauptquartier',
            self::HUB                   => 'Hub',
            self::IRON_SMELTER          => 'Eisenhütte',
            self::SHIPYARD              => 'Raumwerft',
            self::PROBE_LAB             => 'Sondenlabor',
            self::RECYCLING_PLANT       => 'Recycling-Anlage',
            self::TELESCOPE             => 'Teleskop',
            self::RESEARCH_LAB          => 'Forschungslabor',
            self::DEPOT                 => 'Depot',
            self::WATER_RECLAIMER       => 'Wasseraufbereitung',
            self::AGRI_DOME             => 'Agrarkuppel',
            self::ATMOSPHERIC_PROCESSOR => 'Atmosphärenprozessor',
            self::CONSTRUCTION_YARD     => 'Bauhof',
            self::HOSPITAL              => 'Krankenhaus',
            self::CULTURAL_CENTER       => 'Kulturzentrum',
            self::TEMPLE                => 'Tempel',
            self::PLASTIC_RESIN_MINE    => 'Kunstharzmine',
            self::TRITIUM_MINE          => 'Tritiummine',
            self::ALUMINUM_REFINERY     => 'Aluminiumraffinerie',
            self::COPPER_REFINERY       => 'Kupferraffinerie',
            self::TITANIUM_REFINERY     => 'Titanraffinerie',
            self::STEEL_SMELTER         => 'Stahlwerk',
            self::CHIP_FAB              => 'Chipfabrik',
            self::COMPOSITE_PLANT       => 'Verbundstoffwerk',
            self::HULL_FOUNDRY          => 'Rumpfgießerei',
            self::SHIELD_ASSEMBLER      => 'Schildwerk',
            self::ACADEMY               => 'Akademie',
            self::OFFICER_QUARTERS      => 'Offiziersquartier',
            self::PLANETARY_SHIELD      => 'Planetenschild',
            self::DEFENSE_TURRET        => 'Geschützturm',
            self::SENSOR_ARRAY          => 'Sensorphalanx',
            self::AA_BATTERY            => 'Flugabwehrbatterie',
            self::SPACEPORT             => 'Raumhafen',
            self::INDUSTRIAL_COMPLEX    => 'Industriekomplex',
        };
    }
}
