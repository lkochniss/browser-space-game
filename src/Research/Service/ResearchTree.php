<?php

declare(strict_types=1);

namespace App\Research\Service;

use App\Building\Service\BuildQueueCapCalculator;
use App\Building\ValueObject\BuildingType;
use App\Fleet\Service\DriveService;
use App\Research\Exception\ResearchNodeNotFoundException;
use App\Research\Model\Prerequisite\BuildingLevelPrerequisite;
use App\Research\Model\Prerequisite\ResearchLevelPrerequisite;
use App\Research\Model\ResearchNode;
use App\Resource\Service\MiningResearch;
use App\Resource\ValueObject\ResourceType;
use App\Ship\ValueObject\ShipType;

/**
 * T-025 zentrale Research-Tree-Konfiguration.
 * T-170: Tier-Mapping für Tech-Tree-Gating.
 *
 * Foundation-Stub-Nodes (mining_efficiency_1, ftl_tier_1) bleiben für
 * existing Tests + spätere Branch-Erweiterung (T-026). T-170 ergänzt 6
 * Tier-1-Nodes mit Building-Prereqs die echte Buildings unlocken.
 *
 * T-069 Lab-Tier-Gating:
 *   - Tier-1 (Foundation): requiredLabLevel = 1
 *   - Tier-2 (Mid-Game): requiredLabLevel = 2
 *   - Tier-3 (Endgame): requiredLabLevel = 3
 *
 * Effective Lab-Level (T-025c) = Primary-Lab.Level + sum(Booster-Decay).
 * `StartResearchCommandService` wirft `LabLevelTooLowException` wenn der
 * berechnete Wert unter `node.requiredLabLevel` liegt.
 */
class ResearchTree
{
    /** T-297: Kosten- und Dauerfaktor je Stufe für Forschungen ohne Stufengrenze. */
    public const INFINITE_LEVEL_GROWTH = 1.6;

    /** @var array<string, ResearchNode> */
    private array $nodes;

    public function __construct()
    {
        $this->nodes = [];

        // T-167: T-025-Stub-Nodes (mining_efficiency_1, ftl_tier_1) entfernt.
        // T-026 Antrieb-Tree + T-127 Mining-Industry-Branch haben eigene Nodes.

        // T-170 Tier-1 Tech-Tree-Nodes (gated buildings)
        $this->register(new ResearchNode(
            slug: 'basic_mining',
            name: 'Grundlagen-Bergbau',
            description: sprintf('Schaltet %s und %s frei.', BuildingType::COAL_MINE->getLabel(), BuildingType::COPPER_MINE->getLabel()),
            baseDurationSeconds: 240,
            maxLevel: 1,
            prerequisites: [
                new BuildingLevelPrerequisite(BuildingType::IRON_MINE, 1),
            ],
            resourceCostBase: [
                ResourceType::IRON_ORE->value => 100,
            ],
        ));
        // T-301: Eisen und Kohle liefern die ersten Minen. Stufe 4 passt noch in die Lagergrenze der Heimat.
        $this->register(new ResearchNode(
            slug: MiningResearch::NODE,
            name: 'Fördertechnik',
            description: 'Alle Minen fördern mehr: Stufe 1 bringt 40 %, jede weitere weniger, ohne Stufengrenze.',
            baseDurationSeconds: 600,
            maxLevel: null,
            prerequisites: [
                new ResearchLevelPrerequisite('basic_mining', 1),
            ],
            resourceCostBase: [
                ResourceType::IRON_ORE->value => 100,
                ResourceType::COAL->value => 50,
            ],
            levelGrowth: self::INFINITE_LEVEL_GROWTH,
        ));
        $this->register(new ResearchNode(
            slug: 'metallurgy',
            name: 'Metallurgie',
            description: sprintf(
                'Schaltet %s, %s und %s frei.',
                BuildingType::IRON_SMELTER->getLabel(),
                BuildingType::CONSTRUCTION_YARD->getLabel(),
                BuildingType::INDUSTRIAL_COMPLEX->getLabel(),
            ),
            baseDurationSeconds: 480,
            maxLevel: 1,
            prerequisites: [
                new ResearchLevelPrerequisite('basic_mining', 1),
                new BuildingLevelPrerequisite(BuildingType::IRON_MINE, 2),
            ],
            resourceCostBase: [
                ResourceType::IRON_ORE->value => 200,
                ResourceType::COAL->value => 100,
            ],
        ));
        $this->register(new ResearchNode(
            slug: 'astronomy',
            name: 'Astronomie',
            description: sprintf('Schaltet %s und %s frei.', BuildingType::TELESCOPE->getLabel(), BuildingType::PROBE_LAB->getLabel()),
            baseDurationSeconds: 480,
            maxLevel: 1,
            prerequisites: [
                new ResearchLevelPrerequisite('basic_mining', 1),
                new BuildingLevelPrerequisite(BuildingType::HQ, 2),
            ],
            resourceCostBase: [
                ResourceType::IRON_ORE->value => 150,
                ResourceType::COPPER_ORE->value => 80,
            ],
        ));
        $this->register(new ResearchNode(
            slug: 'shipbuilding',
            name: 'Schiffbau',
            description: sprintf('Schaltet die %s frei.', BuildingType::SHIPYARD->getLabel()),
            baseDurationSeconds: 720,
            maxLevel: 1,
            prerequisites: [
                new ResearchLevelPrerequisite('metallurgy', 1),
                new BuildingLevelPrerequisite(BuildingType::IRON_SMELTER, 1),
            ],
            resourceCostBase: [
                ResourceType::IRON_BAR->value => 100,
                ResourceType::COPPER_ORE->value => 100,
            ],
        ));
        // T-397
        $this->register(new ResearchNode(
            slug: 'heavy_salvage',
            name: 'Schwere Bergung',
            description: sprintf('Schaltet das Schiff %s frei.', ShipType::SALVAGE_LARGE->getLabel()),
            baseDurationSeconds: 1200,
            maxLevel: 1,
            prerequisites: [
                new ResearchLevelPrerequisite('shipbuilding', 1),
                new BuildingLevelPrerequisite(BuildingType::SHIPYARD, 1),
            ],
            resourceCostBase: [
                ResourceType::IRON_BAR->value => 200,
                ResourceType::ALUMINUM_ORE->value => 100,
            ],
            requiredLabLevel: 2,
        ));
        $this->register(new ResearchNode(
            slug: 'advanced_mining',
            name: 'Tier-2-Bergbau',
            description: sprintf('Schaltet %s, %s, %s und %s frei.', BuildingType::SILICON_MINE->getLabel(), BuildingType::ALUMINUM_MINE->getLabel(), BuildingType::TITANIUM_MINE->getLabel(), BuildingType::URANIUM_MINE->getLabel()),
            baseDurationSeconds: 960,
            maxLevel: 1,
            prerequisites: [
                new ResearchLevelPrerequisite('metallurgy', 1),
                new BuildingLevelPrerequisite(BuildingType::IRON_SMELTER, 1),
            ],
            resourceCostBase: [
                ResourceType::IRON_BAR->value => 150,
                ResourceType::COPPER_ORE->value => 150,
            ],
        ));
        $this->register(new ResearchNode(
            slug: 'recycling',
            name: 'Recycling-Verfahren',
            description: sprintf('Schaltet die %s frei.', BuildingType::RECYCLING_PLANT->getLabel()),
            baseDurationSeconds: 480,
            maxLevel: 1,
            prerequisites: [
                new ResearchLevelPrerequisite('basic_mining', 1),
                new BuildingLevelPrerequisite(BuildingType::HQ, 2),
            ],
            resourceCostBase: [
                ResourceType::IRON_ORE->value => 150,
                ResourceType::COPPER_ORE->value => 100,
            ],
        ));

        // T-064: Bauzeit-Boost für alle Buildings. Multiplikativer Stack mit Planet-
        // Type-Bonus (T-063). 3 Levels — jede +10% Speed. L3 ≈ ×1.331 = -25% Duration.
        $this->register(new ResearchNode(
            slug: 'construction_speed_1',
            name: 'Effiziente Bauverfahren',
            description: 'Alle Gebäude werden schneller gebaut: je Stufe 10 % mehr Tempo.',
            baseDurationSeconds: 600,
            maxLevel: 3,
            prerequisites: [
                new ResearchLevelPrerequisite('metallurgy', 1),
                new BuildingLevelPrerequisite(BuildingType::IRON_SMELTER, 1),
            ],
            resourceCostBase: [
                ResourceType::IRON_BAR->value => 150,
                ResourceType::COPPER_ORE->value => 100,
            ],
        ));

        // T-365: Plätze der Bauschlange, siehe BuildQueueCapCalculator.
        $this->register(new ResearchNode(
            slug: BuildQueueCapCalculator::WAITING_RESEARCH,
            name: 'Bauleitung',
            description: 'In der Bauschlange jedes Planeten warten mehr Aufträge: ein Platz je Stufe.',
            baseDurationSeconds: 600,
            maxLevel: 3,
            prerequisites: [
                new ResearchLevelPrerequisite('metallurgy', 1),
                new BuildingLevelPrerequisite(BuildingType::IRON_SMELTER, 1),
            ],
            resourceCostBase: [
                ResourceType::IRON_BAR->value => 300,
                ResourceType::COPPER_ORE->value => 200,
            ],
        ));
        $this->register(new ResearchNode(
            slug: BuildQueueCapCalculator::PARALLEL_RESEARCH,
            name: 'Parallelbau',
            description: 'Auf jedem Planeten laufen 2 Bauaufträge gleichzeitig, dazu warten höchstens 4.',
            baseDurationSeconds: 86_400,
            maxLevel: 1,
            prerequisites: [
                new ResearchLevelPrerequisite(BuildQueueCapCalculator::WAITING_RESEARCH, 3),
            ],
            resourceCostBase: [
                ResourceType::IRON_BAR->value => 4000,
                ResourceType::SILICON->value => 2000,
            ],
        ));

        // T-094d: Logistik erhöht die Planetengrenze (PlayerPlanetCapCalculator), keine Bauaufträge mehr (T-365).
        $this->register(new ResearchNode(
            slug: 'logistics_1',
            name: 'Logistik-Optimierung',
            description: 'Du darfst mehr Planeten besitzen: einer mehr je Stufe.',
            baseDurationSeconds: 600,
            maxLevel: 3,
            prerequisites: [
                new ResearchLevelPrerequisite('metallurgy', 1),
                new BuildingLevelPrerequisite(BuildingType::IRON_SMELTER, 1),
            ],
            resourceCostBase: [
                ResourceType::IRON_BAR->value => 150,
                ResourceType::COPPER_ORE->value => 100,
            ],
        ));

        // T-026 Antriebs-Tree: 4 Standard + 3 FTL.
        // Gating-Chain:
        //   shipbuilding (T-170) → SHIPYARD baubar
        //   propulsion_hydrogen (Standard-Foundation, braucht SHIPYARD L1)
        //   propulsion_ion → propulsion_fusion → propulsion_antimatter
        //   ftl_hyperdrive (braucht propulsion_fusion L1) — schaltet Inter-System-Travel frei
        //   ftl_warp (braucht ftl_hyperdrive L1) — Tier-2-FTL (Wormhole-Tech)
        //   ftl_jumpdrive (braucht ftl_warp L1) — Tier-3, Endgame
        $this->register(new ResearchNode(
            slug: 'propulsion_hydrogen',
            name: 'Wasserstoff-Antrieb',
            description: 'Grundlage der Antriebsforschung. Voraussetzung für bessere Antriebe und den Überlichtflug.',
            baseDurationSeconds: 360,
            maxLevel: 1,
            prerequisites: [
                new ResearchLevelPrerequisite('shipbuilding', 1),
                new BuildingLevelPrerequisite(BuildingType::SHIPYARD, 1),
            ],
            resourceCostBase: [
                ResourceType::IRON_BAR->value => 80,
                ResourceType::SILICON->value => 60,
            ],
        ));
        $this->register(new ResearchNode(
            slug: 'propulsion_ion',
            name: 'Ionen-Antrieb',
            description: 'Sparsamer Antrieb für Flüge im System.',
            baseDurationSeconds: 540,
            maxLevel: 1,
            prerequisites: [
                new ResearchLevelPrerequisite('propulsion_hydrogen', 1),
            ],
            resourceCostBase: [
                ResourceType::IRON_BAR->value => 120,
                ResourceType::COPPER_ORE->value => 80,
            ],
            requiredLabLevel: 2,
        ));
        $this->register(new ResearchNode(
            slug: 'propulsion_fusion',
            name: 'Fusions-Antrieb',
            description: 'Starker Antrieb für Flüge im System. Voraussetzung für den Überlichtflug.',
            baseDurationSeconds: 900,
            maxLevel: 1,
            prerequisites: [
                new ResearchLevelPrerequisite('propulsion_ion', 1),
            ],
            resourceCostBase: [
                ResourceType::IRON_BAR->value => 200,
                ResourceType::TITANIUM_ORE->value => 80,
            ],
            requiredLabLevel: 2,
        ));
        $this->register(new ResearchNode(
            slug: 'propulsion_antimatter',
            name: 'Antimaterie-Antrieb',
            description: 'Der beste Antrieb für Flüge im System.',
            baseDurationSeconds: 1800,
            maxLevel: 1,
            prerequisites: [
                new ResearchLevelPrerequisite('propulsion_fusion', 1),
            ],
            resourceCostBase: [
                ResourceType::URANIUM_ORE->value => 100,
                ResourceType::TITANIUM_ORE->value => 200,
            ],
            requiredLabLevel: 3,
        ));
        $this->register(new ResearchNode(
            slug: 'ftl_hyperdrive',
            name: 'Hyperraum-Antrieb (FTL Tier-1)',
            description: 'Schaltet Flüge in andere Systeme frei.',
            baseDurationSeconds: 1200,
            maxLevel: 1,
            prerequisites: [
                new ResearchLevelPrerequisite('propulsion_fusion', 1),
            ],
            resourceCostBase: [
                ResourceType::IRON_BAR->value => 300,
                ResourceType::URANIUM_ORE->value => 80,
            ],
            requiredLabLevel: 2,
        ));
        $this->register(new ResearchNode(
            slug: 'ftl_warp',
            name: 'Warp-Antrieb (FTL Tier-2)',
            description: 'Schnellere Flüge zwischen Systemen mit größerer Sprungweite.',
            baseDurationSeconds: 1800,
            maxLevel: 1,
            prerequisites: [
                new ResearchLevelPrerequisite('ftl_hyperdrive', 1),
            ],
            resourceCostBase: [
                ResourceType::IRON_BAR->value => 500,
                ResourceType::URANIUM_ORE->value => 150,
                ResourceType::TITANIUM_BAR->value => 50, // T-339
            ],
            requiredLabLevel: 3,
        ));
        $this->register(new ResearchNode(
            slug: 'ftl_jumpdrive',
            name: 'Sprungantrieb (FTL Tier-3)',
            description: 'Der beste Überlichtantrieb: Sprünge fast ohne Zeitverlust.',
            baseDurationSeconds: 3600,
            maxLevel: 1,
            prerequisites: [
                new ResearchLevelPrerequisite('ftl_warp', 1),
                new ResearchLevelPrerequisite('propulsion_antimatter', 1),
            ],
            resourceCostBase: [
                ResourceType::URANIUM_ORE->value => 300,
                ResourceType::TITANIUM_BAR->value => 200, // T-339
            ],
            requiredLabLevel: 3,
        ));

        // T-295: Effizienz je Antriebsart. Stufe 1 kostet weniger als der Hyperraum-Antrieb, Stufe 10 das 69-Fache von Stufe 1 (T-297).
        $this->register(new ResearchNode(
            slug: DriveService::SYSTEM_EFFICIENCY,
            name: 'Effizienz Systemantrieb',
            description: 'Flüge im System: jede Stufe etwas schneller und sparsamer, ohne Stufengrenze.',
            baseDurationSeconds: 900,
            maxLevel: null,
            prerequisites: [
                new ResearchLevelPrerequisite('propulsion_ion', 1),
            ],
            resourceCostBase: [
                ResourceType::IRON_BAR->value => 20,
                ResourceType::COPPER_ORE->value => 10,
            ],
            requiredLabLevel: 2,
            levelGrowth: self::INFINITE_LEVEL_GROWTH,
        ));
        $this->register(new ResearchNode(
            slug: DriveService::INTERSTELLAR_EFFICIENCY,
            name: 'Effizienz Sternenantrieb',
            description: 'Flüge zwischen Systemen: jede Stufe etwas schneller und sparsamer, ohne Stufengrenze.',
            baseDurationSeconds: 900,
            maxLevel: null,
            prerequisites: [
                new ResearchLevelPrerequisite('ftl_hyperdrive', 1),
            ],
            resourceCostBase: [
                ResourceType::IRON_BAR->value => 20,
                ResourceType::TITANIUM_ORE->value => 10,
                ResourceType::URANIUM_ORE->value => 5,
            ],
            requiredLabLevel: 2,
            levelGrowth: self::INFINITE_LEVEL_GROWTH,
        ));

        // T-102: Mark-Tier-Research für Combat-Schiff-Klassen (5 Familien × 2
        // Mk-Tiers = 10 Nodes). Mk I ist ohne Research baubar; Mk II/III brauchen
        // jeweils das eine Tier tiefere Node + `shipbuilding`. Cost/Lab-Level
        // skaliert mit Mk-Tier. T-128 wird die Branch zusätzlich orchestrieren
        // (Building-Bonuses etc.); T-102 registriert die Nodes als Foundation.
        $shipMarkFamilies = ['frigate', 'destroyer', 'cruiser', 'battleship', 'carrier'];
        foreach ($shipMarkFamilies as $family) {
            $this->register(new ResearchNode(
                slug: $family . '_mk2',
                name: sprintf('%s Mk II', ucfirst($family)),
                description: sprintf('Schaltet die Kampfschiffklasse %s Mk II frei.', ucfirst($family)),
                baseDurationSeconds: 720,
                maxLevel: 1,
                prerequisites: [
                    new ResearchLevelPrerequisite('shipbuilding', 1),
                ],
                resourceCostBase: [
                    ResourceType::IRON_BAR->value => 200,
                    ResourceType::CHIP->value => 50,
                ],
                requiredLabLevel: 2,
            ));
            $this->register(new ResearchNode(
                slug: $family . '_mk3',
                name: sprintf('%s Mk III', ucfirst($family)),
                description: sprintf('Schaltet die stärkste Kampfschiffklasse %s Mk III frei.', ucfirst($family)),
                baseDurationSeconds: 1800,
                maxLevel: 1,
                prerequisites: [
                    new ResearchLevelPrerequisite($family . '_mk2', 1),
                ],
                resourceCostBase: [
                    ResourceType::IRON_BAR->value => 600,
                    ResourceType::CHIP->value => 200,
                    ResourceType::COMPOSITE->value => 50,
                ],
                requiredLabLevel: 3,
            ));
        }
    }

    private function register(ResearchNode $node): void
    {
        $this->nodes[$node->slug] = $node;
    }

    public function get(string $slug): ResearchNode
    {
        if (!isset($this->nodes[$slug])) {
            throw new ResearchNodeNotFoundException($slug);
        }

        return $this->nodes[$slug];
    }

    public function has(string $slug): bool
    {
        return isset($this->nodes[$slug]);
    }

    /**
     * @return list<ResearchNode>
     */
    public function all(): array
    {
        return array_values($this->nodes);
    }

    /**
     * T-025c Geometric-Decay-Aggregator (D1).
     *
     * Bewusste Opt-In-Mechanik: Primary-Lab ist Anchor (1.0), Booster geben mit
     * absteigender Decay 0.5^(i+1) Bonus. Höchster Booster-Level zuerst sortiert
     * (max Bonus für Player) — danach 0.25×, 0.125× ...
     *
     *   effectiveLab = primaryLvl + sum_i(sorted_desc[i] × 0.5^(i+1))
     *
     * Beispiele:
     *   primary=10, boosters=[10]               → 10 + 10×0.5 = 15.0
     *   primary=10, boosters=[10, 8, 1]         → 10 + 5 + 2 + 0.125 = 17.125
     *   primary=1,  boosters=[1, 1, 1]          → 1 + 0.5 + 0.25 + 0.125 = 1.875
     *   primary=L, boosters=[]                  → L (kein Multi-Lab-Bonus)
     *
     * Pure-Function, testbar ohne Player-/EM-Setup.
     *
     * @param list<int> $boosterLvls
     */
    public function computeEffectiveLabLevel(int $primaryLvl, array $boosterLvls): float
    {
        $sorted = $boosterLvls;
        rsort($sorted);
        $effective = (float) $primaryLvl;
        foreach ($sorted as $idx => $level) {
            $effective += $level * (0.5 ** ($idx + 1));
        }

        return $effective;
    }
}
