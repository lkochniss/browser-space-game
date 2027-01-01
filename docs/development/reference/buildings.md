---
title: "Buildings"
date: 2027-01-01
description: "Ist-Stand: Buildings"
---

# Buildings

## BuildingTypes

41 Typen, aus `BuildingCostConfig`, `BuildingDurationConfig`, `BuildingType` und `BuildingUnlockConfig` (Stand 2026-12-30).

| Type | Kosten (L1) | Pop | Bauzeit L1 | Slots | Unique | Strom je Lvl | Lager m³/Lvl | Forschung |
|------|-------------|-----|------------|-------|--------|--------------|--------------|-----------|
| `IRON_MINE` | 50 IRON_ORE | 5 | 10 s | 1 | nein | -3 | 50 | frei |
| `COAL_MINE` | 30 IRON_ORE | 5 | 10 s | 1 | nein | -3 | 50 | `basic_mining` 1 |
| `COPPER_MINE` | 60 IRON_ORE | 5 | 10 s | 1 | nein | -3 | 50 | `basic_mining` 1 |
| `SILICON_MINE` | 80 IRON_ORE | 5 | 10 s | 1 | nein | -3 | 50 | `advanced_mining` 1 |
| `ALUMINUM_MINE` | 80 IRON_ORE | 5 | 10 s | 1 | nein | -3 | 50 | `advanced_mining` 1 |
| `TITANIUM_MINE` | 100 IRON_ORE | 5 | 10 s | 1 | nein | -3 | 50 | `advanced_mining` 1 |
| `URANIUM_MINE` | 100 IRON_ORE, 30 COAL | 10 | 10 s | 1 | nein | -3 | 50 | `advanced_mining` 1 |
| `HQ` | 200 IRON_ORE, 100 COAL | 20 | 120 s | 3 | ja | -1 | 2.500 | frei |
| `HUB` | 50 IRON_ORE, 25 COAL | 0 | 30 s | 1 | nein | +75 (L1) | 0 | frei |
| `IRON_SMELTER` | 200 IRON_ORE, 100 COAL | 15 | 60 s | 1 | nein | -8 | 50 | `metallurgy` 1 |
| `SHIPYARD` | 500 IRON_ORE, 100 COAL, 200 ALUMINUM_ORE, 50 TITANIUM_ORE | 30 | 120 s | 3 | ja | -15 | 0 | `shipbuilding` 1 |
| `PROBE_LAB` | 200 IRON_ORE, 100 SILICON, 50 COPPER_ORE | 15 | 60 s | 2 | ja | -10 | 0 | `astronomy` 1 |
| `RECYCLING_PLANT` | 250 IRON_ORE, 100 COPPER_ORE, 80 SILICON | 10 | 60 s | 2 | ja | -6 | 100 | `recycling` 1 |
| `TELESCOPE` | 150 IRON_ORE, 200 SILICON, 100 COPPER_ORE | 10 | 90 s | 2 | ja | -10 | 0 | `astronomy` 1 |
| `RESEARCH_LAB` | 200 IRON_ORE (Upgrade-Basis siehe unten) | 15 | 90 s | 3 | ja | -10 | 0 | frei |
| `DEPOT` | 100 IRON_ORE, 50 COAL | 5 | 30 s | 2 | nein | -1 | 1000 für die gewählte Art | frei |
| `WATER_RECLAIMER` | 100 IRON_ORE | 5 | 30 s | 1 | nein | -1 | 0 | frei |
| `AGRI_DOME` | 100 IRON_ORE | 5 | 30 s | 1 | nein | -1 | 0 | frei |
| `ATMOSPHERIC_PROCESSOR` | 100 IRON_ORE | 5 | 30 s | 1 | nein | -1 | 0 | frei |
| `CONSTRUCTION_YARD` | 200 IRON_BAR, 100 SILICON | 10 | 60 s | 2 | ja | -8 | 0 | `metallurgy` 1 |
| `HOSPITAL` | 250 IRON_ORE, 50 COPPER_ORE | 30 | 60 s | 1 | ja | -5 | 0 | frei |
| `CULTURAL_CENTER` | 200 IRON_ORE, 50 SILICON | 20 | 60 s | 1 | ja | -5 | 0 | frei |
| `TEMPLE` | 150 IRON_ORE | 15 | 40 s | 1 | ja | -5 | 0 | frei |
| `PLASTIC_RESIN_MINE` | 80 IRON_ORE | 5 | 10 s | 1 | nein | -3 | 50 | frei |
| `TRITIUM_MINE` | 100 IRON_ORE, 30 COAL | 10 | 10 s | 1 | nein | -3 | 50 | frei |
| `ALUMINUM_REFINERY` | 100 IRON_BAR | 10 | 60 s | 1 | nein | -8 | 50 | frei |
| `COPPER_REFINERY` | 100 IRON_BAR | 10 | 60 s | 1 | nein | -8 | 50 | frei |
| `TITANIUM_REFINERY` | 150 IRON_BAR | 15 | 60 s | 1 | nein | -8 | 50 | frei |
| `STEEL_SMELTER` | 200 IRON_BAR, 50 COPPER_ORE | 20 | 60 s | 1 | nein | -8 | 50 | frei |
| `CHIP_FAB` | 150 IRON_BAR, 100 SILICON | 20 | 80 s | 1 | nein | -8 | 50 | frei |
| `COMPOSITE_PLANT` | 200 IRON_BAR, 50 ALUMINUM_ORE | 20 | 70 s | 1 | nein | -8 | 50 | frei |
| `HULL_FOUNDRY` | 300 IRON_BAR, 100 TITANIUM_ORE | 30 | 120 s | 1 | nein | -8 | 50 | frei |
| `SHIELD_ASSEMBLER` | 250 IRON_BAR, 100 SILICON | 25 | 90 s | 1 | nein | -8 | 50 | frei |
| `ACADEMY` | 300 IRON_BAR, 80 SILICON | 30 | 120 s | 2 | nein | -0 | 0 | frei |
| `OFFICER_QUARTERS` | 200 IRON_BAR, 50 COPPER_ORE | 20 | 80 s | 2 | nein | -0 | 0 | frei |
| `PLANETARY_SHIELD` | 800 STEEL, 100 CHIP, 50 COMPOSITE, 20 SHIELD_MODULE (T-339) | 40 | 120 s | 2 | ja | -100 | 0 | frei |
| `DEFENSE_TURRET` | 300 STEEL, 150 IRON_BAR | 15 | 50 s | 1 | nein | -30 | 0 | frei |
| `SENSOR_ARRAY` | 250 IRON_BAR, 80 CHIP | 15 | 60 s | 2 | ja | -20 | 0 | frei |
| `AA_BATTERY` | 250 STEEL, 100 IRON_BAR | 15 | 50 s | 1 | nein | -40 | 0 | frei |
| `SPACEPORT` | 500 IRON_ORE, 100 COAL | 10 | 60 s | 2 | ja | 0 | 0 | frei |
| `INDUSTRIAL_COMPLEX` | 500 IRON_BAR, 200 SILICON | 30 | 120 s | 6 | ja | 0 | 0 | `metallurgy` 1 |

Pop-Cap je Level: `HQ` +25, `HUB` +100, `HOSPITAL` +20. `CULTURAL_CENTER` +2 %/Level auf Mining und Refinement (max. +20 %), der Einsatz der Raffinerien bleibt dabei gleich (T-241).
`TEMPLE` und die vier Verteidigungsgebäude haben noch keinen Effekt und sind [gesperrt](#wirkungslose-gebäude-t-362). Strom erzeugt nur `HUB` (`50 + 25 × Level`).

Kostenfaktor auf die Basis (T-364, `BuildingCostConfig::getCost()`): Neubau 1, Ausbau von Stufe 1, 2 und 3 je × 1,5, danach je Stufe × 2
(ab Level 20 zusätzlich Kosten-Soft-Cap), aufgerundet:

| Ausbau von Stufe | 0 (Neubau) | 1 | 2 | 3 | 4 | 5 |
|------------------|-----------|---|---|---|---|---|
| Faktor | 1 | 1,5 | 2,25 | 3,375 | 6,75 | 13,5 |
| HQ, IRON_ORE / COAL | 200 / 100 | 300 / 150 | 450 / 225 | 675 / 338 | 1.350 / 675 | 2.700 / 1.350 |

Die Spalte Pop gilt für jede Stufe (T-304).

Bauzeit in Sekunden (T-311): `min(Basis / 30 × 3^aktuellesLevel, Basis × 2^aktuellesLevel)`. `Basis` ist die Bauzeit ohne Division (Tabellenwert × 30), `aktuellesLevel` ist 0 beim Neubau. Die Spalte Bauzeit L1 zeigt daher `Basis / 30`. Jeder Ausbau dauert bis einschließlich Stufe 9 dreimal so lang wie der vorige, ab dem Ausbau auf Stufe 11 nur noch doppelt so lang (9 → 10 liegt dazwischen).

Ausnahme `RESEARCH_LAB` (T-251): Der Neubau kostet nur Eisen, damit Forschung vom Spielstart aus erreichbar ist.
Upgrades skalieren von einer eigenen Basis (200 IRON_ORE, 100 SILICON, 50 COPPER_ORE), L1 auf L2 kostet also
300 / 150 / 75. Reparaturkosten leiten sich vom Neubau ab und sind damit auf jedem Level reine Eisenkosten.

## Wirkungslose Gebäude (T-362)

`BuildingWithoutEffectException::find(planet, type)` ist die einzige Regel. Sie lehnt Neubau und Ausbau ab, vor allen anderen Prüfungen.

| Fall | Bedingung | Grund (`RefusalText`) |
|------|-----------|-----------------------|
| `TEMPLE`, `PLANETARY_SHIELD`, `DEFENSE_TURRET`, `SENSOR_ARRAY`, `AA_BATTERY` | `BuildingType::hasEffect()` ist falsch | "... hat noch keine Wirkung ..." |
| `PLASTIC_RESIN_MINE`, `TRITIUM_MINE` | Planet ohne Vorkommen mit Menge über 0 | "... gibt es kein Vorkommen." |

- Gilt für Konsole, Web, Gouverneur (`buildAt`, `upgradeAt`, `findBlocker`) und Bauschlange. Ein wartender Auftrag aus einem alten Spielstand wird beim Start entfernt und erstattet (`BuildQueueStarter`).
- Vorhandene Gebäude bleiben stehen, verbrauchen weiter Strom und lassen sich abreißen und reparieren. Ein schon laufender Bau wird fertig.
- Die Verteidigungswerte unten stehen im Code, aber kein Spielweg greift einen Planeten an. Wer das ändert, passt `hasEffect()` an.
- Jeder `BuildingType` hat einen Beschreibungssatz (`getDescription()`, ohne `default`). Das Web zeigt ihn in der Bauliste, die Konsole listet alle Sätze vor der Auswahl in `Gebäude bauen`.
- Andere Minen sind auch ohne Vorkommen baubar.

## Bauprozess (T-009 + T-062)

- Player dispatched `BuildBuildingCommand(planetId, buildingType)` über CommandBus
- Service prüft Resources + freie Pop, zieht Cost ab, assigniert Pop, fügt Building hinzu, persistiert
- Pop bleibt assigned solange Building existiert
- T-062: Service injiziert `ClockInterface` + `BuildingDurationConfig`; setzt `finishedAt = now + duration`
- T-236/T-214: Alle Wirkungen rechnen mit `Building::getEffectiveLevel(?$now)`: `level`, wenn ready, sonst `level - 1` (min. 0). Ein Neubau zählt damit 0 und wirkt nirgends, ein Ausbau arbeitet mit der alten Stufe weiter, nach Fälligkeit gilt die neue
- Das betrifft Förderung, Versorger (Wasser, Nahrung, Sauerstoff), Hütten, Recycling, Strom (Erzeugung und Verbrauch), Verteidigung samt Sensoren, die Freischaltungen (`SHIPYARD`, `PROBE_LAB`, `TELESCOPE`, `RESEARCH_LAB`, `ACADEMY`, Gebäude-Voraussetzungen der Forschung), Lagervolumen, Pop-Cap, `CULTURAL_CENTER`, `CONSTRUCTION_YARD`, HQ-Slot- und Queue-Bonus und den Crew-Cap (`OFFICER_QUARTERS`)
- Bei Stufe 0 wird die Stromerzeugung übersprungen: die HUB-Formel `50 + 25 × Level` hat einen Sockel
- Wer eine neue Wirkung einbaut, nimmt `getEffectiveLevel($now)`, nicht `isReady` + `getLevel`. `isReady` steht nur für "läuft noch ein Auftrag" (Bau-Queue, Ausbau, Abbruch, Anzeige)

`Building::isReady(?DateTimeImmutable $now)`:
- `finishedAt === null` → ready (Legacy/Tests)
- `finishedAt !== null && now === null` → konservativ NOT ready
- `finishedAt !== null && now !== null` → `finishedAt <= now`

## Upgrade (T-010 + T-062)

- `UpgradeBuildingCommand(planetId, buildingId)` über CommandBus
- T-232, T-365: Ausbauen lässt sich ein vorhandenes Gebäude, fertig oder im Bau. Ein wartender Ausbau startet erst, wenn das Gebäude fertig ist (`BuildQueueStarter`). Ein laufender Ausbau-Abbruch stellt die vorige Stufe nicht früher fertig
- Cost: `base × Kostenfaktor` ([Tabelle](#buildingtypes)), nur für Resources. Jede Stufe bindet so viele Einwohner wie der Neubau (T-304),
  Abbruch und Abriss geben genau diese wieder frei
- Bauzeit: `min(Basis / 30 × 3^level, Basis × 2^level)` Sekunden, `level` ist das aktuelle Level (siehe oben)
- Während Upgrade-Phase: `level` ist schon das Ziel-Level, `finishedAt` liegt in der Zukunft. Alle Wirkungen und der Stromverbrauch bleiben auf der alten Stufe (`getEffectiveLevel`, siehe [Bauprozess](#bauprozess-t-009--t-062)). Auch der Ausbau des einzigen HUB oder Versorgers unterbricht nichts
- Failing Validation → kein State-Change

## Domain-Exceptions

| Exception | Trigger |
|-----------|---------|
| `InsufficientResourcesException` | Resource-Bestand < Cost |
| `InsufficientPopulationException` | freie Pop < Pop-Cost |
| `PlanetNotFoundException` | PlanetId existiert nicht |
| `BuildingNotFoundException` | BuildingId nicht auf gefundenem Planet |
| `BuildingUnderConstructionException` | Ausbau eines Gebäudes, das noch gebaut oder ausgebaut wird (T-232) |
| `InvalidStorageKindException` | Depot ohne Lagerart, oder Lagerart bei einem anderen Gebäude (T-257) |
| `BuildingMaxLevelReachedException` | Ausbau über die höchste Stufe (`BuildingType::getMaxLevel()`, T-331): Raumhafen 1, Industriekomplex 4 |
| `SpaceportNotNeededException` | Raumhafen auf der Heimat: sie zählt schon als Raumhafen (T-331) |
| `IndustrialComplexSiteException` | Industriekomplex auf der Heimat, ohne fertigen Raumhafen oder neben einer Mine (T-340) |
| `MineOnIndustrialWorldException` | Mine neben einem Industriekomplex (T-340) |

Alle extenden `\DomainException`. Failing Validation → kein State-Change (Pre-Check vor Mutation).

## Cap-Recalc

- **Pop-Cap** (T-006/T-062): `Planet::addBuilding(building, ?now)` triggert auto `recalculatePopulationCap(?now)`. `UpgradeBuildingCommandService` ruft expliziten Recalc mit `now`. **Cap zählt pro Gebäude `getEffectiveLevel($now)`** (T-062/T-236).
- **`ConstructionCompletionProcessor`** (T-062): TickProcessor läuft als ERSTER pro Tick und ruft `recalculatePopulationCap($now)` — sobald ein Hub fertig wird, fließt der Cap-Bonus im selben Tick ein. Idempotent. T-313: dieselbe Rechnung läuft außerdem beim Laden und vor Bauaktionen über `ConstructionCompletionService` ([tick.md](tick.md#bauabschluss-ohne-tick-t-313)).
- **Lager** (T-257): ein Volumen je Lagerart, live berechnet, siehe [Lager je Art](#lager-je-art-t-257).

## Refinement (T-003)

`IRON_SMELTER` ist kein Mining-Building, sondern Refinement-Building. Mapping nicht in `ResourceBuildingMap` sondern in `RefinementConfig`. Eigener Tick-Processor (`RefinementProductionProcessor`).

## Tech-Tree-Locks (T-170)

Nur die Buildings in der Tabelle unten sind hinter Forschung gesperrt. Alle anderen sind frei baubar,
auch Tier-2-Refineries, Crew- und Defense-Buildings (Stand Code).

`BuildingUnlockConfig::requiredResearch(BuildingType): ?{slug, level}` ist Single-
Source-of-Truth. `BuildBuildingCommandService` validiert vor Cost-Check und wirft
`BuildingLockedException`. Demo-CLI Build-Menu zeigt locked Buildings als
🔒 mit Reason.

| Forschung | Unlocks |
|-----------|---------|
| `basic_mining` | COAL_MINE, COPPER_MINE |
| `metallurgy` | IRON_SMELTER, CONSTRUCTION_YARD, INDUSTRIAL_COMPLEX |
| `astronomy` | TELESCOPE, PROBE_LAB |
| `shipbuilding` | SHIPYARD |
| `advanced_mining` | SILICON_MINE, ALUMINUM_MINE, TITANIUM_MINE, URANIUM_MINE |
| `recycling` | RECYCLING_PLANT |

Forschungen selbst haben Building-Prereqs ("currently-has-ready"). Vollständiges
Tier-Mapping: research.md.

## Strategic Buildings (Voraussetzungs-Gates)

| Building | Gate | Helper | Cross-Domain |
|----------|------|--------|--------------|
| `SHIPYARD` | Schiffsbau | `Planet::hasShipyard($now)` / `getShipyardLevel($now)` | T-011, ships.md |
| `PROBE_LAB` | Sondenbau | `Planet::hasProbeLab($now)` / `getProbeLabLevel($now)` | T-013, probes.md |
| `TELESCOPE` | Galaxy-Discovery | `Planet::getTelescopeLevel($now)` | T-018, discovery.md |
| `RECYCLING_PLANT` | DEBRIS-Konversion: je Stufe und Tick 2 Stück, Chancen je Schrottart (T-396) | (über `RecyclingProcessor` ausgewertet) | T-021, [resources.md](resources.md#recycling-mechanik-t-021) |
| `RESEARCH_LAB` | Forschungs-Voraussetzung + Speed-Multiplier | `Planet::getResearchLabLevel($now)` | T-025, research.md |
| `SPACEPORT` | Entladen von Fracht ohne Verlust-Regel | `Planet::hasSpaceport($now)` / `getCargoLanding($now)` | T-331, ships.md |

## Raumhafen (T-331)

- Kosten 500 `IRON_ORE`, 100 `COAL`, 10 Pop, Bauzeit 60 s, 2 Slots, kein Strom, keine Forschung, kein Lager
- Höchste Stufe 1: Ausbau wird mit `BuildingMaxLevelReachedException` abgelehnt, und die Konsole sowie `BuildOptionService` bieten keinen Ausbau an
- Heimat: `Planet::hasSpaceport()` ist auf dem Heimatplaneten immer wahr (auch in alten Spielständen). Der Neubau dort wirft `SpaceportNotNeededException`
- Ohne Raumhafen landen nur Grundstoffe, mit Verlust: [Entladen auf einem Planeten](ships.md#entladen-auf-einem-planeten-t-213)
- Zählt erst, wenn fertig: ein Neubau oder Ausbau in der Bauschlange hat keine Wirkung

## Industriekomplex (T-340)

Macht eine Kolonie zur Industriewelt: Alle Raffinerien (Rezepte aus `RefinementConfig`) verarbeiten dort mehr, Minen gibt es nicht.

- Werte in der Tabelle [BuildingTypes](#buildingtypes). Höchste Stufe 4, kein Strom, kein Lager
- Wirkung: `Planet::getIndustryMultiplier($now)` = 1 + 0,25 × wirksame Stufe, auf den Durchsatz. Der Einsatz wächst mit
  ([Refinement](resources.md#refinement-mechanik-t-003)). Recycling und Versorger sind keine Raffinerien und bekommen nichts
- Seine 30 Arbeiter je Stufe zählen zum Bedarf der [Arbeiterquote](population.md#arbeiterquote-t-271)
- Vorkommen bleiben liegen. Nach dem Abriss lassen sie sich wieder abbauen

| Regel | Umsetzung |
|-------|-----------|
| Nur auf einer Kolonie mit fertigem Raumhafen und ohne Minen | `BuildBuildingCommandService::findSiteBlocker()`, `IndustrialComplexSiteException` mit `IndustrialComplexRefusal`. Eine Mine im Bau oder Abriss zählt noch als Mine (`Planet::hasMine()`, `BuildingType::isMine()`). Ein Raumhafen, dessen Abriss läuft oder in der [Bauschlange](#bau-queue-t-365) wartet, zählt nicht mehr (`Planet::hasLastingSpaceport()`, T-365) |
| Keine Mine daneben | dieselbe Methode, `MineOnIndustrialWorldException`. Der Komplex zählt vom Einreihen oder Baubeginn bis zum Ende seines Abrisses |
| Raumhafen bleibt, solange der Komplex steht, gebaut wird oder in der Bauschlange wartet | `DemolishBuildingCommandService::findBlocker()`, `BuildingNotDemolishableException` |
| Letzte Eisenmine | auf einer Kolonie mit fertigem Raumhafen, dessen Abriss nicht wartet, abreißbar, sonst und auf der Heimat geschützt |

Sackgassen: Der Komplex lässt sich immer abreißen und sein Neubau abbrechen. Eine Kolonie ohne Mine bekommt Eisen von der Heimat, deren
letzte Eisenmine nie weg kann. Fehlt der Einsatz, pausieren die Raffinerien, verloren geht nichts. Auf einem Planeten der Größe TINY
(8 Plätze) passt neben Komplex und Raumhafen nichts mehr.

Die Konsole zeigt im Baumenü bei gesperrten Einträgen (Komplex und Minen) 🔒 mit dem Grund, das Web denselben Satz aus `RefusalText`.

## Lager je Art (T-257)

Ein Planet hat fünf Lagerarten (`StorageKind`), jede mit eigener Grenze in m³. Jeder Rohstoff gehört genau
einer Art an (`ResourceType::getStorageKind()`). Ein volles Schüttgutlager hält Wasser, Nahrung und Sauerstoff
nicht auf. Bevölkerung belegt auf Planeten kein Lager. Fracht von Schiffen und Stationen bleibt ein gemeinsames Volumen.

| `StorageKind` | Name | Rohstoffe | Grundlager m³ | Gebäude, m³ je Stufe |
|---------------|------|-----------|---------------|----------------------|
| `WATER_TANK` | Wassertank | WATER | 2100 | — |
| `GAS_TANK` | Gasbehälter | OXYGEN | 1000 | — |
| `COLD_STORAGE` | Kühllager | FOOD | 2520 | — |
| `BULK` | Schüttgutlager | alle FINITE und DEBRIS | 5000 | HQ 2.500, Minen 50, `RECYCLING_PLANT` 100 |
| `WAREHOUSE` | Lagerhaus | alle REFINED | 2000 | Hütten und Fabriken 50 |

Das `DEPOT` vergrößert je Stufe die dafür gewählte Art um 1000 m³ (`BuildingType::DEPOT_VOLUME_PER_LEVEL`).

Begründung der Werte:

- Schüttgut behält das frühere gemeinsame Grundlager. Alte Spielstände verlieren dort keinen Platz.
- Lagerhaus: Die teuersten Kosten der ersten Stufe passen ohne Depot hinein (`TRANSPORT_LARGE`, 1000 IRON_BAR = 1500 m³).
- Wasser und Nahrung: Platz für je 2100 Einheiten (Nahrung braucht 1,2 m³), rund 91 Ticks Verbrauch bei 225 Einwohnern. Der
  Startvorrat von 1950 passt hinein (T-305), ebenso Vorräte (1920) und Tank eines Kolonieschiffs für 2 Schritte (T-333, vorher 2000).
  Der Wert steht nur im Code, nicht je Planet: Er gilt auch für alte Spielstände, ohne Migration.
- Depot: 1000 m³ auf 2 Bauplätzen, je Bauplatz so viel wie das frühere Lagerhaus. Die Kosten sind unverändert.
- `PLASTIC_RESIN` liegt beim Schüttgut (verpackt), damit es dem Trinkwasser keinen Platz nimmt.

```
cap(Art) = Art.getBaseVolume() + Σ building.getStorageVolume(Art, $now)
```

### Grundgebäude bis Stufe 4 passen ins Lager (T-364)

**Regel:** Für die Grundgebäude ist mit der [Startaufteilung](#schüttgut-aufteilen-t-357) und ohne Depot jede Kostenposition bis Stufe 4 höchstens so groß wie die
Grenze ihres Rohstoffs. Grundgebäude sind `HQ`, die Versorger (`WATER_RECLAIMER`, `AGRI_DOME`, `ATMOSPHERIC_PROCESSOR`), alle Minen und `IRON_SMELTER`.

- Gezählt werden Grundlager, HQ Stufe 1 (beim HQ-Ausbau die Ausgangsstufe) und je Vorkommen eine Mine Stufe 1.
- Rohstoffe mit 0 % Anteil (kein Vorkommen auf dem Planeten) zählen nicht. Ohne HQ (Kolonien bekommen keins geschenkt) gilt die Regel für Ausbauten nicht.
- Alle anderen Gebäude (`SHIPYARD`, `TELESCOPE` und spätere) dürfen ein Depot oder andere Anteile verlangen.

Das HQ gibt dafür das kleinste Vielfache von 250 m³ Schüttgutlager, mit dem die Regel auf allen Planetentypen gilt. Nötig je HQ-Stufe =
(Menge × m³ / Anteil − Lager ohne HQ) / HQ-Stufe. Am engsten ist die Heimat mit sieben Vorkommen (Lager ohne HQ: 5.000 + 7 × 50 = 5.350 m³):

| Position | Menge × m³ / Anteil | nötig je HQ-Stufe | gerundet |
|----------|---------------------|-------------------|----------|
| COAL, `IRON_SMELTER` auf Stufe 4 (HQ Stufe 1) | 338 × 1,8 / 8 % = 7.605 | 2.255 | **2.500** |
| COAL, `HQ` auf Stufe 4 (HQ Stufe 3) | 338 × 1,8 / 8 % = 7.605 | 752 | 1.000 |
| IRON_ORE, `HQ` und `IRON_SMELTER` auf Stufe 4 | 675 × 2,0 / 55 % = 2.455 | 0 | 0 |

Das Lagerhaus wächst mit dem HQ nicht: Kein Grundgebäude kostet Barren oder Fertigwaren, der kleinste Wert ist 0.

`FirstUpgradesFitStorageTest` prüft Regel und kleinsten Wert für alle Grundgebäude und Planetentypen. Wer Kosten, Anteile oder Rauminhalte ändert,
muss `BuildingType::HQ_BULK_VOLUME_PER_LEVEL` danach neu bestimmen.

### Wahl der Lagerart

- `BuildBuildingCommand` und `UpgradeBuildingCommand` haben `storageKind`: Pflicht beim Depot, bei anderen
  Gebäuden verboten (`InvalidStorageKindException`, ohne Zustandsänderung).
- `buildings.storage_kinds` (JSON-Liste, eine Art je Stufe in Baureihenfolge) speichert die Wahl.
  `Building::raiseLevel()` hängt an, `setLevel()` kürzt beim Abbruch.
- Stufen ohne Eintrag (`NULL`, frühere Lagerhäuser) zählen als Schüttgutlager.
- Ein Neubau erhöht die Kapazität erst nach Fertigstellung, ein Ausbau wirkt bis dahin mit der alten Stufe (T-236).
  Ohne `$now` gilt jedes Gebäude mit `finishedAt` als noch in Arbeit: die Spielzeit immer übergeben.

### Planet-API

| Methode | Zweck |
|---------|-------|
| `getStorageVolumeCapacity(StorageKind, ?now): int` | Grenze der Art in m³ |
| `getStorageVolumeUsed(StorageKind): int` | Σ Menge × m³ der Rohstoffe dieser Art |
| `getStorageVolumeFree(StorageKind, ?now): int` | freier Platz, mindestens 0 |
| `maxAddableQuantity(R, qty, ?now): int` | wie viel davon in das Lager der Art von R passt, bei Schüttgut höchstens bis zum Anteil |

`PlanetStatus::$storages` liefert Belegung und Grenze je Art, `BuildingStatus::$storageKinds` die Arten eines Depots.

### Volles Lager (T-213)

Produktion pausiert, wenn das Lager ihrer Art voll oder die Grenze des Rohstoffs erreicht ist: Vorkommen und Zutaten bleiben erhalten. Überschuss aus
Recycling und Erstattung verfällt. Beim Entladen verfällt er nur außerhalb des Schüttgutlagers, Schüttgut bleibt an Bord (T-357).
Die Grenze setzt `StockLedger` durch, siehe [resources.md](resources.md#bestandsänderungen-t-213).

### Grenze je Rohstoff

Damit der erste Rohstoff eine geteilte Art nicht allein füllt, hat jeder Rohstoff je Planet eine Grenze in Prozent
der Kapazität seiner Lagerart. Sie wächst mit dem Depot. Schüttgut hat eigene Regeln, siehe
[Schüttgut aufteilen](#schüttgut-aufteilen-t-357). Für die übrigen Lagerarten gilt:

- Vorgabe (`StorageKind::getDefaultLimitPercent()`): 25 % im Lagerhaus (333 Barren im Grundlager), sonst 100 %.
- Der Spieler setzt 0 bis 100 % mit `SetStorageLimitCommand(playerId, planetId, resource, percent)`. Andere Werte:
  `InvalidStorageLimitException`. Fremder Planet: `PlanetNotFoundException`. Schüttgut: `BulkStorageLimitException`.
  Die Summe darf über 100 % liegen.
- Die Grenze bremst nur die Produktion (`mine`, `refine`, `produce`). Entladen, Recycling und Erstattung begrenzt
  allein die Lagerart. Ein Bestand über der Grenze bleibt, bis er verbraucht ist, pausiert die Produktion.
- `planets.storage_limits` (JSON, Rohstoff → Prozent) enthält nur gesetzte Werte. `NULL` heißt: überall die Vorgabe.
- Kostet etwas mehr als die Grenze (bei Grundgebäuden erst [ab Stufe 5](#grundgebäude-bis-stufe-4-passen-ins-lager-t-364)), muss der Spieler sie erhöhen oder ein Depot bauen (z. B. `TRANSPORT_LARGE`:
  1000 IRON_BAR, Vorgabe im Grundlager 333). Die Konsole sagt das, siehe [Hinweis](#hinweis-auf-fehlenden-lagerplatz-t-263).

| Methode auf `Planet` | Zweck |
|----------------------|-------|
| `getStorageLimitPercent(R): int` | gesetzter Wert oder Vorgabe, bei Schüttgut der Anteil |
| `setStorageLimitPercent(R, percent)` | setzen, 0 bis 100, nicht für Schüttgut |
| `getBulkShares(): array` | alle Anteile im Schüttgutlager, zusammen 100 |
| `setBulkShares(percents)` | alle Anteile auf einmal, fehlende Stoffe bekommen 0 % |
| `getStorageLimitQuantity(R, ?now): int` | Grenze als Menge, abgerundet |
| `getDeliverableQuantity(R, ?now): int` | wie viel von R höchstens liegen kann, wenn es geliefert wird: bei Schüttgut der Anteil, sonst die Lagerart |
| `maxProducibleQuantity(R, qty, ?now): int` | wie viel die Produktion noch einlagern darf (Lagerart und Grenze) |
| `maxAddableQuantity(R, qty, ?now): int` | wie viel jede andere Gutschrift einlagern darf: Lagerart, bei Schüttgut auch der Anteil |
| `physicalRoom(R, ?now): int` | freier Platz der Lagerart, ohne Blick auf die Grenze |

`PlanetStatus::$storageLimits` liefert je Rohstoff Prozent, Bestand, Grenze und ob der Spieler sie gesetzt hat.

### Schüttgut aufteilen (T-357)

Alle Schüttgut-Stoffe eines Planeten teilen das Schüttgutlager unter sich auf. Die Anteile ergeben immer genau 100 %.

- **Startwert:** Eisenerz 55 %, die übrigen Schüttgut-Vorkommen zusammen 45 % zu gleichen Teilen (der Teilungsrest geht an die ersten
  in der Reihenfolge des Enums), alles andere 0 %. Heimat mit sechs weiteren Vorkommen: Kohle, Kupfer und Silizium 8 %, Aluminium, Titan
  und Uran 7 %. Ohne weiteres Vorkommen hat Eisenerz 100 %. Der Startwert steht nicht in der Datenbank, solange der Spieler nichts setzt.
- **Setzen:** `SetBulkSharesCommand(playerId, planetId, percents)` setzt alle Anteile in einem Schritt. Jeder ist eine ganze Zahl von 0 bis 100,
  sonst `InvalidBulkSharesException` (`$sum` ist gesetzt, wenn nur die Summe nicht stimmt). Fremder Planet: `PlanetNotFoundException`. Umverteilen kostet nichts.
- **Der Anteil gilt für jeden Weg:** Förderung, Entladen, Handelsroute, Recycling und Erstattung füllen einen Stoff höchstens bis zu
  seinem Anteil. Bei 0 % kommt nichts an. Beim Entladen und auf Routen bleibt der Rest an Bord, bei Recycling und Erstattung verfällt er mit Hinweis.
- **Ausnahme Gründung:** Vorräte und Fracht des Kolonieschiffs begrenzt nur das Lager, nicht der Anteil. Das Schiff ist danach weg, und der
  Spieler konnte vorher nichts verteilen. Ebenso das Startguthaben der Demo.
- **Bestand über dem Anteil** bleibt liegen. Andere Stoffe wachsen weiter, bis das Lager voll ist. Dann hilft [Bestand abwerfen](#bestand-abwerfen-t-357).
- **Alte Spielstände:** Beim Lesen rechnet `getBulkShares()` gesetzte Werte und alte Vorgaben der Vorkommen im gleichen Verhältnis auf 100 % um (größte Reste
  zuerst). Eine Heimat, auf der nur die 35 % aus dem Claim (T-318) stehen, und ein Stand ohne eigene Werte bekommen den Startwert. Bestände ändern sich nicht.
- **0 % ist nie endgültig:** Wartet ein Schiff mit Fracht, deren Anteil voll oder 0 % ist, verteilt der Spieler neu.

### Bestand abwerfen (T-357)

`DiscardStockCommand(playerId, planetId, resource, amount)` wirft eine gewählte Menge jedes Rohstoffs weg, auch außerhalb des Schüttgutlagers.
Gutgeschrieben wird nichts. Menge unter 1: `InvalidDiscardAmountException`, mehr als der Bestand: `InsufficientStockException`,
fremder Planet: `PlanetNotFoundException`. `DiscardStockCommandService::check()` prüft dasselbe ohne Buchung, für die Rückfrage in Web und Konsole.

### Hinweis auf fehlenden Lagerplatz (T-263)

`StorageShortfallService::find(planets, cost, now, onlyMissing)` (in `GameState`, ändert nichts) liefert je
Rohstoff mit Kosten über der Grenzmenge einen `StorageShortfall` (Rohstoff, Lagerart, Kosten, Grenze,
`raiseLimitSuffices`: fassen 100 % der Lagerart die Kosten). Kosten gleich der Grenze zählen nicht. Schüttgut-Kosten eines Baus müssen gemeinsam ins Lager passen, damit Umverteilen reicht (T-357). Bei
Forschungen zählt die Summe über alle Planeten des Spielers, wie bei der Bezahlung.

| Ort in der Konsole | Verhalten |
|--------------------|-----------|
| Menüs `Gebäude bauen`, `Gebäude ausbauen`, `Schiff bauen`, `Sonde bauen`, `Forschung` | Eintrag erhält ` [über Lagergrenze: iron_bar 333]` (Rohstoff und Grenze), nur wenn der Bestand die Kosten nicht deckt (T-385, wie im Web). Bereits gebaute einmalige Gebäude nicht. |
| Ablehnung wegen fehlender Rohstoffe | Die Fehlermeldung nennt für jeden Rohstoff über der Grenze, dessen Bestand nicht reicht: `Lagerplatz fehlt: <R> kostet <K>, die Grenze ist <G>.` plus `Grenze anheben (Lagergrenzen).`, bei Schüttgut `Anteile neu verteilen (Schüttgut aufteilen), bei vollem Lager auch Bestand abwerfen.`, oder `Depot der Art <Lagerart> ausbauen.` |

Grenzen werden nicht selbst geändert. Ein gekennzeichneter Eintrag im Ausbau-Menü lässt sich über die Nummer
oder den vollen Text samt Kennzeichen wählen.

## Defense-Buildings (T-068)

Zurzeit [gesperrt](#wirkungslose-gebäude-t-362) (T-362).

Planet-Defense gegen NPC-Angriffe (PvE only). Buildings haben eigene HP, die
in der Battle reduziert wird; HP=0 → Building deaktiviert (kein Defense-Beitrag
mehr). Repair-Mechanik mit 24h-Cooldown nach Kampf.

| Building | Stats | maxHp/Lvl | Slot-Size | Unique |
|----------|-------|-----------|-----------|--------|
| `PLANETARY_SHIELD` | +5000 Shield-HP/Lvl (Planet-Buffer) | 100 | 2 | ✓ |
| `DEFENSE_TURRET` | +500 Damage/Lvl | 200 | 1 | — |
| `SENSOR_ARRAY` | +1 Sensor-Range/Lvl | 100 | 2 | ✓ |
| `AA_BATTERY` | +300 Anti-Ship-Damage/Lvl | 150 | 1 | — |

### DefenseStats (live, für T-103-Konsum)

`Planet::getDefenseStats($now): DefenseStats` aggregiert operational Buildings
(wirksame Stufe > 0 + `currentHp > 0`, im Ausbau mit der alten Stufe). VO mit Feldern `shieldHp`, `shieldHpMax`,
`turretDamage`, `sensorRange`, `aaDamage`.

Foundation: `shieldHp == shieldHpMax` (volle Auffüllung). T-103 wird den
Shield-Pool während Battle live runterzählen.

### HP-State pro Building

`Building::currentHp` + `maxHp = level × type.getMaxHpPerLevel()`. Initial bei
Build-Complete auf voll (`restoreFullHp()`). Upgrade synchronisiert HP auf
neuen Max-Wert.

### Repair-Mechanik (T-068, T-361)

`RepairBuildingCommand(planetId, buildingId)` setzt Zustand und Trefferpunkte auf 100 % (`Building::restore()`). Reparatur erzeugt keine Rohstoffe und bindet keine Einwohner.

Sperrgründe liefert `RepairBuildingCommandService::findBlocker()`, gemeinsam für Konsole und Web, ändert nichts:

| Grund | Exception |
|-------|-----------|
| Zustand und Trefferpunkte beide 100 % (`getOverallCondition()`) | `BuildingNotDamagedException` |
| Abriss läuft | `BuildingBeingDemolishedException` |
| Bau oder Ausbau läuft | `BuildingUnderConstructionException` |
| Wartezeit nach Kampfreparatur | `RepairCooldownActiveException` |
| Rohstoffe fehlen | `InsufficientResourcesException` |

Kosten `getCost()`:

| Fall | Kosten | Wartezeit |
|------|--------|-----------|
| Verfall (Zustand unter 100) | fehlender Anteil (100 minus `getOverallCondition()`) der Kosten der obersten Stufe, aufgerundet. Kosten der Stufe `level - 1` für den Ausbau | keine |
| Kampfschaden (Zustand 100, Trefferpunkte darunter) | 30 % der Grundkosten (Stufe 0), aufgerundet (`REPAIR_COST_PERCENT`) | 24 h (`REPAIR_COOLDOWN_SECONDS`), nur zwischen zwei Kampfreparaturen |

Die Wartezeit gilt nur, solange der Zustand 100 ist (`lastRepairAt` wird nur bei Kampfreparatur gesetzt). Die Reparatur nach Verfall setzt sie nicht.

### Sensor-Range (T-074 Hook)

`Player::hasSensorInSystem(SolarSystem $sys, int $range, ?$now): bool` —
prüft ob irgendein Player-Planet im **selben** System ein operational
SENSOR_ARRAY mit `level >= $range` hat. Cross-System-Adjacency folgt mit
T-007b. T-074 Pirate-Spawn-Service ruft das beim Spawn auf um T-161
Notifications zu dispatchen.

## Power-Net (T-065 Energy-System)

Live-berechnete Power-Bilanz pro Planet. Bei Unter-Versorgung drosseln
Mining/Refinement/Renewable-Production proportional.

### Producer + Consumer

| Building | Production / Lvl | Consumption / Lvl |
|----------|------------------|-------------------|
| `HUB` | `50 + 25 × Lvl` | 1 |
| `HQ` | 0 | 1 |
| `DEPOT` | 0 | 1 |
| Renewable (W/F/O) | 0 | 1 |
| Mines (alle 9) | 0 | 3 |
| Hospital / Cultural-Center / Temple | 0 | 5 |
| `RECYCLING_PLANT` | 0 | 6 |
| Refineries (alle 9 inkl. IRON_SMELTER) | 0 | 8 |
| `CONSTRUCTION_YARD` | 0 | 8 |
| Lab-Trio (Research/Probe/Telescope) | 0 | 10 |
| `SHIPYARD` | 0 | 15 |
| `ACADEMY` / `OFFICER_QUARTERS` / `SPACEPORT` / `INDUSTRIAL_COMPLEX` | 0 | 0 |
| `SENSOR_ARRAY` (T-068) | 0 | 20 |
| `DEFENSE_TURRET` (T-068) | 0 | 30 |
| `AA_BATTERY` (T-068) | 0 | 40 |
| `PLANETARY_SHIELD` (T-068) | 0 | 100 |

T-071 Power-Plants (Solar/Fusion/Antimatter) erweitern die Producer-Liste.

### Throttle-Mechanik (Q1=b)

```
ratio = min(1.0, produced / max(1, consumed))
```

Bei `consumed = 0` → ratio = 1.0. Drosselung wirkt auf:

- `ResourceProductionProcessor` (Mining) — ganze Menge bei voller Versorgung × `ratio`, der Bruchteil verteilt sich über die Ticks (T-344)
- `RefinementProductionProcessor` — `recipe.outputAmount × level × ratio` (dazu Fördertechnik, Arbeiterquote und Industriekomplex), der Bruchteil verteilt sich über die Ticks (`TickLength::unitsInTick()`, T-344)
- `RenewableProductionProcessor` — `produced = floor(totalLevel × baseRate × ratio)`

Strategic-Unique-Buildings (Shipyard/Lab/etc.) konsumieren weiter, drosseln aber
nichts — sie haben keinen Production-Output. Pop-Survival kann durch Power-
Mangel erodieren (Renewable drosselt → W/F/O sinkt → Pop stirbt) — realistic.

### Arbeiterquote neben der Stromdrossel (T-271)

Die [Arbeiterquote](population.md#arbeiterquote-t-271) ist ein eigener Faktor und ersetzt die Stromdrossel nicht.
Sie wirkt auf Mining, Refinement und Recycling, nicht auf Renewable (Versorger). Strom und Quote multiplizieren sich,
bei Mining zusätzlich mit Fördertechnik und Planetentyp. Versorger und Strom-Erzeugung laufen bei Arbeitermangel voll.

### API

| Methode | Zweck |
|---------|-------|
| `Planet::getPowerProduced($now): int` | Σ Produktion aller Gebäude mit wirksamer Stufe |
| `Planet::getPowerConsumed($now): int` | Σ Verbrauch aller Gebäude mit wirksamer Stufe |
| `Planet::getPowerBalance($now): int` | produced - consumed |
| `Planet::getPowerThrottleRatio($now): float` | clamp(0..1) |

Live-computed, kein DB-Feld. Per-Building-Priorisierung wäre T-065b
(Player-Allocation manuell).

## Tick-Reihenfolge

Die tatsächliche Reihenfolge steht in [tick.md](tick.md#tick-reihenfolge-ist-stand).

## Building-Uniqueness + Slot-Cap (T-171)

### Strikt-unique (max 1 pro Planet, Folge-Build = `BuildingAlreadyExistsException`)

| Building | Slot-Size | Grund |
|----------|-----------|-------|
| `HQ` (T-172) | 3 | Zentrale Verwaltung, multi sinnlos |
| `RESEARCH_LAB` | 3 | Forschungs-Quelle; Multi-Lab via T-025c über mehrere Planeten |
| `SHIPYARD` | 3 | Schiffbau-Gate, heavy industry |
| `PROBE_LAB` | 2 | Sondenbau-Gate |
| `RECYCLING_PLANT` | 2 | Strategic |
| `TELESCOPE` | 2 | Discovery-Source |
| `CONSTRUCTION_YARD` (T-064b) | 2 | Lokaler Bauzeit-Boost ×1.10/Lvl |
| `HOSPITAL` (T-070) | 1 | +20 Pop-Cap/Lvl; T-186: Mangel-Tod-Reduction |
| `CULTURAL_CENTER` (T-070) | 1 | +2%/Lvl Mining + Refinement (capped +20%) |
| `TEMPLE` (T-070) | 1 | T-186/T-122: Loyalty-Hook |
| `PLANETARY_SHIELD` (T-068) | 2 | +5000 Shield-HP/Lvl |
| `SENSOR_ARRAY` (T-068) | 2 | +1 Sensor-Range/Lvl |
| `SPACEPORT` (T-331) | 2 | Einmal je Planet, Stufe 1; die Heimat braucht keinen |
| `INDUSTRIAL_COMPLEX` (T-340) | 6 | Industriewelt, höchstens Stufe 4 |

> T-182: UNIVERSITY entfernt — war Wort-Mix-Up mit RESEARCH_LAB. Lab ist die
> einzige Forschungs-Einrichtung; +RP-Output-Multi (T-186) gestrichen.

### Non-unique (Multi-Instance erlaubt)

Alles, was in der Tabelle [BuildingTypes](#buildingtypes) `Unique = nein` hat (Mines, Refineries, Renewables,
`DEPOT`, `HUB`, `ACADEMY`, `OFFICER_QUARTERS`, `DEFENSE_TURRET`, `AA_BATTERY`).

### Slot-Cap pro PlanetSize

| Size | Slots |
|------|-------|
| TINY | 8 |
| SMALL | 12 |
| MEDIUM | 18 |
| LARGE | 28 |
| HUGE | 40 |

Die Tabelle ist die Basis. Der wirksame Cap kommt aus `Planet::getEffectiveBuildingSlotCap($now)` (T-319):

```
cap = Basis(PlanetSize) + (Heimatplanet ? 4 : 0) + min(HQ-Stufe - 1, Max(PlanetSize))
```

| Bonus | Wert | Quelle |
|-------|------|--------|
| Heimatplanet | +4 fest, unabhängig von der Größe | `Planet::HOME_SLOT_BONUS`, T-319 |
| HQ ab Stufe 2 | Stufe − 1, gedeckelt | `PlanetSize::getMaxHQSlotBonus()`: TINY 2, SMALL 4, MEDIUM 6, LARGE 8, HUGE 10 (T-172) |

- Die Heimat (MEDIUM, HQ L1) hat damit 22 Plätze. Mit HQ L2 sind es 23.
- Der Heimat-Bonus gilt auch für bestehende Spielstände, weil der Cap bei jedem Aufruf berechnet wird und nicht gespeichert ist.
- HQ-Stufe ist `getHqLevel($now)`, also die wirksame Stufe: Ein laufender HQ-Ausbau zählt erst nach Fertigstellung.
- Anzeige und Prüfung nutzen denselben Wert: `PlanetStatus::$buildingSlotCap` (Web und Konsole) ist der Cap, gegen den `BuildBuildingCommandService` prüft.

`Planet::getBuildingSlotsUsed()` summiert `getSlotSize()` aller Buildings (in-Bau + ready).
`BuildBuildingCommandService` validiert: `used + needed > cap` → `PlanetSlotsFullException`.
Spieler-Strategie: mit knappem Cap zwingt zu Spezialisierung (reine Production-Welt
ohne Mines, oder Mining-Hub ohne Strategic Buildings).

## Cancel + Refund (T-094b)

`CancelBuildCommand(planetId, buildingId)` bricht laufenden Build/Upgrade ab.

| Fall | Effekt |
|------|--------|
| Initial-Build (Level 1, in Bau) | Building wird gelöscht; 50% Resource-Refund (floor); 100% Pop released |
| Upgrade (Level N+1, in Bau) | Level → N, beim Depot samt gewählter Lagerart (T-257), finishedAt=null (sofort wieder ready); 50% Upgrade-Cost-Refund; 100% Upgrade-Pop released |
| Bereits ready | `BuildingNotInProgressException` |

Ein Ausbau beginnt immer auf einem fertigen Gebäude (T-232), die Rückkehr zu Level N stellt also nichts früher fertig. Wartende Ausbauten desselben Gebäudes fallen beim Abbruch weg und kommen voll zurück (T-365).

Was von der Erstattung nicht ins Lager passt, verfällt (T-213).

Refund-Rate ist hardcoded 50% — zukünftig via Logistics-Forschung anhebbar (T-094c-Folge).

**Alte Aufträge (T-364):** Abbruch und Abriss rechnen mit den heutigen Kosten je Stufe (`DemolitionRefund` ruft `getCost()` je Stufe auf).
Eine vor T-364 bezahlte Stufe (× 2 je Stufe) ist damit nie höher erstattet, als sie bezahlt wurde. Wer Kosten später **erhöht**, muss das neu lösen.

## Zustand (T-361)

Jedes Gebäude hat einen Zustand in Prozent (`Building::getCondition()`, Spalte `buildings.condition_percent`, NULL = 100). Er sinkt nur, wenn der Planet eine Ruine ist ([planets.md](planets.md#ruine-t-361)). Die Trefferpunkte der Verteidigung zählen dazu, `getOverallCondition()` nimmt den niedrigeren Wert.

| Punkt | Regel |
|-------|-------|
| Förderung | `ResourceProductionProcessor` multipliziert die Förderung je Mine mit dem Zustand: beschädigte Minen schaffen nur ihren Anteil |
| Verarbeitung | `RefinementProductionProcessor` wie bei Minen, anteilig |
| Versorger, Strom | laufen voll, unabhängig vom Zustand |
| Abriss | Die oberste Stufe zählt in `DemolitionRefund` nur mit ihrem Zustand (`intdiv(Kosten × Zustand, 100)`) |
| Anzeige | Konsole: `[Zustand N %]` in der Gebäudeliste und Reparaturauswahl. Web: Reparaturknopf je beschädigtem Gebäude |

## Abriss (T-261)

`DemolishBuildingCommand(planetId, buildingId)` startet den Abriss eines fertigen Gebäudes.

| Punkt | Verhalten |
|-------|-----------|
| Dauer | halbe Bauzeit der aktuellen Stufe, inklusive der Bauzeit-Boni; belegt einen Platz in der Bauschlange |
| Wirkung | ab Start keine (`getEffectiveLevel()` = 0: Strom, Lager, Wohnraum, Förderung, Boni); Slot und Bevölkerung bleiben bis zum Ende belegt |
| Ende | Fällig ab der Abriss-Zeit. Verbucht wird es beim nächsten Laden des Spielstands, vor einer Bauaktion, im Tick oder nach dem letzten Tick des Vorspulens (T-313, [Bauabschluss](tick.md#bauabschluss-ohne-tick-t-313)). `ConstructionCompletionProcessor` entfernt das Gebäude, gibt die Bevölkerung frei und erstattet je Rohstoff die Hälfte (abgerundet) aller bezahlten Stufen, die oberste nur anteilig zu ihrem [Zustand](#zustand-t-361); die Lagergrenze gilt ohne das Gebäude |
| Lagerverlust | Was ohne das Gebäude nicht mehr passt, verfällt am Ende (`StockLedger::expireOverCapacity`, höchstens das Volumen dieses Gebäudes, größte Bestände zuerst). Hinweis über `pullOverflow()`, auch für verfallene Erstattung; Web auf jeder Seite, Konsole vor dem Menüpunkt |
| Bezahlte Stufen | `Building::paidLevels` zählt Neubau und Ausbau. Gratis-Stufen (Startgebäude) erstatten nichts und binden keine Bevölkerung. Spielstände von vorher gelten als unbezahlt |
| Abgelehnt | HQ; HUB ohne zweiten wirkenden HUB, Eisenmine ohne zweite wirkende Eisenmine (außer auf einer Kolonie mit fertigem Raumhafen, T-340), Raumhafen neben einem Industriekomplex (`BuildingNotDemolishableException`); Bau oder Ausbau läuft (`BuildingUnderConstructionException`); Abriss läuft (`BuildingBeingDemolishedException`, auch beim Ausbau); volle Bauschlange |
| Web (T-336) | `DemolishBuildingCommandService::findBlocker()` ist die gemeinsame Sperrprüfung von Konsole und Web; ändert nichts. Die Web-Seite fragt sie je fertigem Gebäude ab (`BuildOptionService`, `DemolishOption`) und zeigt Sperre und Rückgabe. Die Rückgabe rechnet `DemolitionRefund::of()` für Gutschrift und Anzeige gleich, `getDurationSeconds()` liefert die Dauer |

Ein Abriss lässt sich nicht abbrechen.

## Bau-Queue (T-365)

Je Planet baut immer **nur ein Auftrag**. Weitere Aufträge warten in der Bauschlange und starten von selbst. Ein Auftrag
ist Neubau, Ausbau oder Abriss (`BuildJob`), alle drei teilen sich Bauplatz und Schlange. Die Schlange gilt je Planet,
nicht je Spieler.

| Regel | Wert |
|-------|------|
| Laufend | 1, mit Forschung `parallel_construction` 2 |
| Wartend | 2, je Stufe `build_planning` +1, höchstens 5 (ohne Parallelbau) bzw. 4 (mit Parallelbau) |
| Gesamt | höchstens 6 (laufend und wartend zusammen); der 7. Auftrag wird mit "Bauschlange voll" abgelehnt |
| Bezahlt | Rohstoffe beim Einreihen. Einwohner werden erst beim Start gebunden |
| Start | Der nächste wartende Auftrag beginnt genau zum Ende des vorigen (Zeit, nicht Tick). Ist der Bauplatz frei und die Schlange leer, startet er sofort |
| Bauzeit | Wird beim Start mit den dann gültigen Boni berechnet (Forschung, Planettyp, Bautempo des HQ) |
| Blockiert | Fehlen dem ersten wartenden Auftrag Einwohner, warten alle dahinter. Neuer Versuch nur im Welt-Tick (`WorldTickService`) |
| Entfernen | `RemoveBuildOrderCommand`: wartender Auftrag voll erstattet. Spätere Ausbauten desselben Gebäudes fallen mit weg (voll erstattet). Der nächste startet sofort |
| Abbruch laufender Bau | `CancelBuildCommand`: 50 % Erstattung, wartende Ausbauten dieses Gebäudes fallen weg (voll erstattet). Der nächste startet sofort |
| Erstattung | Was nicht ins Lager passt, verfällt (T-213) |
| Fertiger Abriss | Wird im nächsten Zeitschritt verbucht (Tick oder [fällige Aufträge](tick.md#fällige-aufträge-t-346)), solange Aufträge warten |
| Planetenverlust | Die Schlange verfällt ohne Erstattung |
| Gouverneur | Reiht nie ein. Er baut nur, wenn ein Bauplatz frei und die Schlange leer ist ([governor.md](governor.md)) |
| Alte Spielstände | Mehrere laufende Bauten laufen aus. Neue Aufträge starten erst unter dem Limit |

**Ausbau in der Schlange:** Auch ein noch nicht fertiges Gebäude lässt sich ausbauen, auch mehrfach hintereinander. Jede Stufe
kostet ihren eigenen Preis. Der Ausbau startet erst, wenn das Gebäude fertig ist. Für ein Gebäude mit wartendem Ausbau wird kein
Abriss angenommen, und umgekehrt.

**Bauplätze:** Eingereihte Neubauten belegen ihre Bauplätze schon und gelten für Einzigartigkeit als vorhanden (`Planet`,
`waitingBuilds()`).

**Zählen für die Schlange:** `BuildQueueCapCalculator` ist die einzige Quelle für Zahl der laufenden und wartenden Plätze,
nur aus eigener Forschung. HQ und `logistics_1` ändern die Zahl nicht.

| Forschung | Wirkung | Knoten |
|-----------|---------|--------|
| `build_planning` "Bauleitung" (3 Stufen) | +1 wartender Platz je Stufe | [research.md](research.md#bauschlange-t-365) |
| `parallel_construction` "Parallelbau" (1 Stufe) | 2 laufende Aufträge, wartend höchstens 4 | [research.md](research.md#bauschlange-t-365) |

**HQ-Bautempo (T-365):** Ein HQ gibt `Planet::getHqSpeedMultiplier($now) = 1.0 + 0.05 × intdiv(HQ-Level, 5)`: HQ 0–4 ×1,00,
5–9 ×1,05, 10–14 ×1,10, nur auf seinem Planeten. Es wirkt auf Bau, Ausbau und Abriss dort.

**Services und Dateien:** `BuildQueueService` (Einreihen, Entfernen, Abbruch der Ausbauten), `BuildQueueStarter`
(Start, Blockade, nächster Start), `BuildQueueCapCalculator` (Limits), `BuildOrder` (Model, `position`, `queuedAt`,
Erstattung in `paid`), `DueOrderService` (bucht den Start zur Zeit des Endes, siehe [tick.md](tick.md#fällige-aufträge-t-346)).

## Bauzeit-Boost (T-064)

`ConstructionSpeedResearchConfig::getMultiplier(?Player): float` aggregiert
Forschungs-Multiplier (multiplikativ über Nodes UND Levels). Aktuelle Quellen:

| Node | Wirkung |
|------|---------|
| `construction_speed_1` (Tier-1, 3 Levels) | ×1.10 pro Level → L3 ≈ ×1.331 = -25% Duration |

Build- und Upgrade-Service multiplizieren mit `Planet::getEffectiveConstructionSpeedMultiplier($type)` (T-063 Planet-Type-Bonus). **Decision: nicht retroaktiv** — wirkt nur auf neu gestartete Bauten.

**Lokales Construction-Yard-Building (T-064b):** strikt-unique pro Planet, Slot-Size 2,
gated by `metallurgy` L1. `Planet::getConstructionHubSpeedMultiplier($now) = 1.10^level`
(kein Hub = 1.0). Stackt multiplikativ mit T-064-Forschung + T-063-Planet-Type-Bonus.
Build- und Upgrade-Service multiplizieren alle drei zusammen, dazu das HQ-Bautempo (T-365, siehe [Bau-Queue](#bau-queue-t-365)).

Player kann so eine **Industrie-Welt** spezialisieren: Construction-Yard L5 = ×1.61
nur auf diesem Planeten, kombiniert mit Forschung × Planet-Type-Bonus.
Mehr Verarbeitung bringt der [Industriekomplex](#industriekomplex-t-340).

## Vorschau (T-200)

`BuildBuildingCommandService::findBlocker()` und `UpgradeBuildingCommandService::findBlocker()` liefern die
Domain-Exception, an der die Aktion gerade scheitern würde, ohne etwas zu ändern. Es sind dieselben Prüfungen
wie beim Ausführen. `getDurationSeconds()` liefert die Bauzeit mit allen Boni.

## Geplant

Siehe [Feature-Tickets](../../specs/features/index.md), Domain `Building`.

## Files

- `src/Building/ValueObject/BuildingType.php` (Enum)
- `src/Building/ValueObject/BuildingCost.php` (VO, readonly)
- `src/Building/Service/BuildingCostConfig.php` (Cost je Type, Kostenfaktor je Stufe)
- `src/Building/Service/BuildingDurationConfig.php` (Bauzeit je Type, Skalierung min(Basis / 30 × 3^level, Basis × 2^level))
- `src/Building/Service/ResourceBuildingMap.php` (Mine ↔ Resource)
- `src/Building/Command/BuildBuildingCommand.php` + Handler
- `src/Building/Command/UpgradeBuildingCommand.php` + Handler
- `src/Building/Service/BuildBuildingCommandService.php` (Clock+Duration injected)
- `src/Building/Service/UpgradeBuildingCommandService.php` (Clock+Duration injected)
- `src/Building/Exception/*.php`
- `src/Building/Model/Building.php` (Entity, `isReady`-Methode)
- `src/Tick/Processor/ConstructionCompletionProcessor.php` (T-062)
- `src/Tick/Service/ConstructionCompletionService.php` (T-313: Bauabschluss ohne Tick)
