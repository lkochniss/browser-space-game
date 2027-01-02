---
title: "Research (Forschungs-Framework)"
date: 2026-12-31
description: "Ist-Stand: Research (Forschungs-Framework)"
---

# Research (Forschungs-Framework)

## Zweck (T-025)

Forschung in Echtzeit. Pro Player läuft maximal **1 aktive Forschung**, 3 weitere lassen sich [vormerken](#warteschlange-t-303);
RESEARCH_LAB-Building auf einem Player-Planeten ist Voraussetzung; höheres
Lab-Level reduziert Forschungs-Dauer multiplikativ.

Die Knoten stehen in `ResearchTree`: Gebäude-Freischaltungen, Fördertechnik, Bauverfahren, Logistik und Antriebe sind wirksam.
Die Kampfschiff-Stufen `<family>_mk2` und `<family>_mk3` schalten Mk II und III der Klasse frei (T-398). Ohne den Knoten bleibt die Klasse gesperrt. Ein Teil der übrigen Knoten hat noch keine Wirkung im Spiel (T-362).

## Decisions (2026-06-19, ergänzt 2026-06-22 T-025c)

1. **Wallclock, kein RP-Pool** — `finished_at = now + duration`; Tick-Resolver
   prüft `finished_at <= now` analog FleetArrivalService.
2. **1 Forschung gleichzeitig** — UNIQUE(player_id) auf `active_research`-Tabelle.
3. **Lab-Gate** — mindestens 1 wirksames RESEARCH_LAB (fertig oder im Ausbau) irgendwo beim Player.
4. **Multi-Lab Opt-In (T-025c)** — Player wählt explizit Primary-Lab + N Booster
   (vorher T-025b Auto-Aggregator, jetzt entfernt). Booster kostet Resources,
   Single-Lab bleibt der Default und kostet wie früher.
5. **Frozen-at-Start (T-025c D4)** — Effective-Lab + finished_at + Booster-IDs
   werden bei StartResearch eingefroren. Lab-Upgrade/-Verlust während laufender
   Forschung wird ignoriert.

## Wallclock-Formel

```
effectiveDuration = node.baseDurationSeconds × node.levelGrowth^(targetLevel-1) ÷ pow(1.18, maxLabLevel-1)
```

| Lab-Level | Speed-Multiplier | -% |
|-----------|------------------|----|
| 1 | 1.00× | 0% |
| 2 | 1.18× | -15% |
| 3 | 1.39× | -28% |
| 4 | 1.64× | -39% |
| 5 | 1.93× | -48% |

Resource-Cost skaliert ebenfalls `levelGrowth^(targetLevel-1)`. `levelGrowth` ist 2 (analog Building-Upgrades), bei
[Forschung ohne Stufengrenze](#forschung-ohne-stufengrenze-t-297) 1,6.

`logistics_1` (3 Stufen) hebt je Stufe auch die Höchstzahl der Planeten um 1 ([planets.md](planets.md#planet-cap-pro-player-t-101)).
Die Plätze der Bauschlange kommen nicht mehr von Logistik, sondern von `build_planning` und `parallel_construction` ([Bauschlange](#bauschlange-t-365)).

## Lab-Tier-Gating (T-069)

Jeder Node hat `requiredLabLevel: int = 1` (Default Tier-1). Effective-Lab
(Primary-Lab.Level + Multi-Lab-Booster-Decay, T-025c) muss diesen Wert
erreichen — sonst wirft `StartResearchCommandService` `LabLevelTooLowException`.

| Tier | Required Lab | Beispiele |
|------|--------------|-----------|
| 1 | L1 | basic_mining, mining_efficiency, metallurgy, astronomy, shipbuilding, advanced_mining, recycling, propulsion_hydrogen, construction_speed_1, logistics_1 |
| 2 | L2 | heavy_salvage, propulsion_ion, propulsion_fusion, ftl_hyperdrive |
| 3 | L3 | propulsion_antimatter, ftl_warp, ftl_jumpdrive |

Booster lifting: ein Player mit Primary L2 + Booster L2 (effective 3.0)
schafft Tier-3, ohne ein einzelnes L3-Lab bauen zu müssen. Tradeoff: Cost
(T-025c D2).

Labore verbrauchen Strom ([buildings.md](buildings.md#power-net-t-065-energy-system)), Strommangel verlängert die Forschung nicht.

## Multi-Lab Opt-In (T-025c)

Multi-Lab ist eine **bewusste Entscheidung pro Forschung mit Kosten**. Player wählt
beim Start einen **Primary-Lab-Planet** (Anchor) und optional N **Booster-Lab-
Planeten** aus eigenen Planeten. Beide Mechaniken sind unabhängig: schwächere
Booster sind günstig zu addieren? Nein — Mismatch-Penalty bestraft Schwach-Boost.

### Effective-Lab-Formel (D1, Geometric-Decay 0.5)

```
sorted = boosterLvls sorted desc
effective = primaryLvl + sum_i(sorted[i] × 0.5^(i+1))
```

Beispiele:
- `primary=10, boosters=[]` → 10.0 (Single-Lab, kein Booster-Bonus)
- `primary=10, boosters=[10]` → 15.0
- `primary=10, boosters=[10, 8, 1]` → 17.125
- `primary=1, boosters=[1, 1, 1]` → 1.875 (konvergiert gegen 2)

`ResearchTree::computeEffectiveLabLevel(int, list<int>): float` ist pure Function.

### Cost-Formel (D2, Pauschal + Mismatch-Penalty)

```
baseScaled       = node.resourceCostBase × node.levelGrowth^(targetLevel - 1)
N                = count(boosterLvls)
mismatchPenalty  = sum( max(0, primary - booster)² )    // asymmetrisch
costMultiplier   = 1 + 0.10×N + 0.02×mismatchPenalty
finalCost        = baseScaled × costMultiplier
```

Verhalten (Base 1000, Primary L10):
- `+L10 Booster` → ×1.10 = 1100 (lohnt klar)
- `+L5 Booster`  → ×1.60 = 1600 (grenzwertig)
- `+L1 Booster`  → ×2.72 = 2720 (klar unrentable)
- `+L10+L8`      → ×1.28 = 1280
- Booster > Primary → keine Penalty (gap = `max(0, ...)`)

Konstanten `ResearchDurationConfig::FLAT_BOOSTER_COST` + `MISMATCH_PENALTY` als
Tuning-Knobs.

### Persistence (D3, JSON)

`active_research.primary_planet_id` (string, nullable für legacy) +
`active_research.booster_planet_ids` (json array of UUID-Strings). Frozen bei
StartResearch — Lab-Upgrade/-Verlust während laufender Forschung wird ignoriert.

### Demo-CLI Flow (D5)

1. **Primary Research-Lab** — single-choice aus allen Player-Lab-Planeten
2. **Booster-Labs** — multi-select (Komma-getrennt) aus verbleibenden Lab-Planeten; leere Eingabe oder `keine`
   wählt kein Booster-Lab (T-356)
3. **Node-Auswahl** — Live-Preview von effectiveLab + finalCost + Duration pro Node
4. Confirm → `StartResearchCommand(playerId, slug, primary, [boosters])`

Wenn nur ein Lab-Planet existiert: Step 2 entfällt (auto-empty).

### Default-Verhalten (kein Primary übergeben)

Wenn `StartResearchCommand` ohne `primaryLabPlanetId` aufgerufen wird, wählt der
Service automatisch den Planeten mit dem höchsten Ready-Lab als Primary (kein
Booster). Das macht den klassischen `new StartResearchCommand($playerId, 'slug')`
weiterhin gültig — Test- und API-Friction minimiert.

## Domain-Modell

| Entity | Felder | Zweck |
|--------|--------|-------|
| `ResearchNode` (VO) | slug, name, description, baseDurationSeconds, maxLevel (null = unbegrenzt), levelGrowth, prerequisites: list<{slug,level}>, resourceCostBase: array<resVal,int>, requiredLabLevel (T-069) | Deklarative Tree-Definition |
| `PlayerResearch` | id, player_id, node_slug, level — UNIQUE(player_id, node_slug) | Persistierter Forschungsstand |
| `ActiveResearch` | id, player_id (UNIQUE), node_slug, target_level, started_at, finished_at, primary_planet_id, booster_planet_ids (JSON) | Aktuell laufende Forschung; Multi-Lab-Konstellation frozen at start (T-025c) |

## Services

| Service | Zweck |
|---------|-------|
| `ResearchTree` | Zentrale Node-Konfiguration (analog `BuildingCostConfig`); registriert alle verfügbaren Nodes |
| `ResearchDurationConfig` | Wallclock-Formel + Cost-Skalierung |
| `StartResearchCommandService` | Validation + Effect (Resources abziehen + ActiveResearch persistieren) |
| `ResearchCompletionService` | Globaler Tick-Resolver — `runTickForPlayer(player)` upsert PlayerResearch.level++ und löscht ActiveResearch wenn `finished_at <= now`, dann startet der nächste Eintrag der Warteschlange |
| `ResearchQueueService` | [Warteschlange](#warteschlange-t-303): vormerken, entfernen, nächsten starten, Anzeige mit Wartegrund |

## CommandFlow

```
StartResearchCommand(playerId, nodeSlug)
  ↓
StartResearchCommandService.__invoke
  ↓ Validation: Lab-Gate, kein Active, Node existiert, Max-Level, Prereqs, Resources
  ↓ Effekt: Resources abziehen + ActiveResearch persistieren mit finished_at
  ↓
... (Wallclock vergeht) ...
  ↓
TickForward → ResearchCompletionService.runTickForPlayer
  ↓ ActiveResearch.isFinished(now)? → ja
  ↓ Upsert PlayerResearch.level++ + Remove ActiveResearch
```

## Warteschlange (T-303)

Neben der laufenden Forschung lassen sich `ResearchQueueService::PLACES` = 3 vormerken (`QueuedResearch`, Tabelle `research_queue`),
auch dieselbe mehrfach für mehrere Stufen. `QueueResearchCommand(playerId, slug, primary?, [boosters])`,
`RemoveQueuedResearchCommand(playerId, entryId)`.

- **Beim Vormerken** geprüft: freier Platz, Forschung bekannt, Stufe erlaubt (laufende und vorgemerkte zählen mit), Labore vorhanden.
  Bestand und Voraussetzungen dürfen fehlen. Bezahlt wird nichts, Entfernen kostet nichts
- **Start** mit allen Prüfungen und Kosten von `StartResearchCommandService`, genau zur Zeit, zu der die vorige fertig wurde, auch
  mehrere je Tick und beim Vorspulen. Es zählt der Bestand zu dieser Zeit, samt früher fälliger Abriss-Erstattung ([tick.md](tick.md#fällige-aufträge-t-346)). Nie vor der Vormerkung: sonst wäre die Zeit davor geschenkt
- **Warten:** Kann der erste Eintrag nicht starten, warten alle. Neu versucht wird nach jedem Welt-Tick (`WorldTickService`), nach Vormerken und
  Entfernen. `ResearchQueueService::list()` nennt den Grund, die Konsole zeigt ihn in Status, Forschung und nach `Zeit vorspulen`
- **Keine Sackgasse:** Solange die Schlange wartet, geht der direkte Start weiter. Ein Eintrag, der nie mehr möglich ist
  (Höchststufe inzwischen erreicht), fällt weg
- Ohne gewähltes Labor zählt das stärkste beim Start, gewählte Labore müssen dann noch stehen

## Web-Seite (T-314)

Die Forschungsseite `/research` im Web startet und reiht Forschungen ein, mit denselben Commands wie die Konsole.
Sie wählt kein Labor: gerechnet wird mit dem stärksten Labor ohne Booster. Die Konsole bietet Hauptlabor und Booster an.
Unter 640 px steht jede Forschung als Karte statt als Tabellenzeile (T-323).
Routen und Details: [demo.md](demo.md#web-forschung-t-314).

## Polymorphe Prerequisites (T-170)

ResearchNode.prerequisites ist `list<ResearchPrerequisite>`. 2 Implementations:

| Implementation | Bedingung |
|----------------|-----------|
| `ResearchLevelPrerequisite(slug, level)` | `PlayerResearch[slug].level >= level` |
| `BuildingLevelPrerequisite(BuildingType, level)` | Player hat Building mit wirksamer Stufe >= level auf irgendeinem Planeten (im Ausbau zählt die alte) |

`StartResearchCommandService` implementiert `PlayerResearchLookup` und ruft
`prereq->isMetBy($player, $now, $this)` für jeden Eintrag. `PrerequisiteNotMetException`
zeigt das fehlende Prereq via `describe()` an den Player ("Building iron_mine L2").

Geprüft wird nur beim Start (und beim Start aus der Warteschlange). Ein späterer Abriss ändert an einer laufenden oder
fertigen Forschung nichts.

## Tech-Tree-Tier-Mapping (T-170)

Frei baubar ist alles, was unten nicht steht (siehe [buildings.md](buildings.md#buildingtypes)).

| Forschung | Building-Prereq | Forschungs-Prereq | Unlocks Buildings |
|-----------|-----------------|-------------------|-------------------|
| `basic_mining` | IRON_MINE L1 | — | COAL_MINE, COPPER_MINE |
| `metallurgy` | IRON_MINE L2 (am Start erfüllt: Start-Mine L5) | basic_mining L1 | IRON_SMELTER, CONSTRUCTION_YARD, INDUSTRIAL_COMPLEX |
| `astronomy` | HQ L2 | basic_mining L1 | TELESCOPE, PROBE_LAB |
| `shipbuilding` | IRON_SMELTER L1 | metallurgy L1 | SHIPYARD |
| `heavy_salvage` (T-397) | SHIPYARD L1 | shipbuilding L1 | Schiff `SALVAGE_LARGE`; 200 IRON_BAR, 100 ALUMINUM_ORE, 1200 s, Labor Stufe 2 |
| `advanced_mining` | IRON_SMELTER L1 | metallurgy L1 | SILICON_MINE, ALUMINUM_MINE, TITANIUM_MINE, URANIUM_MINE |
| `recycling` | HQ L2 | basic_mining L1 | RECYCLING_PLANT |

`BuildingUnlockConfig` mappt BuildingType → required Research. `BuildBuildingCommandService`
prüft via `checkUnlock($planet, $type)` vor Cost-Validation und wirft `BuildingLockedException`.

`BuildBuildingCommandService::isUnlockedFor($player, $type)` als Public-Helper für
Demo-CLI / UI (zeigt 🔒 + Reason).

## Antriebs-Tree (T-026)

7 Nodes mit linearer Chain Standard-Antriebe + FTL:
`propulsion_hydrogen → propulsion_ion → propulsion_fusion → propulsion_antimatter`,
parallel `ftl_hyperdrive → ftl_warp → ftl_jumpdrive` (FTL braucht
`propulsion_fusion` als Prereq). `ftl_hyperdrive` L1 schaltet Inter-System-
Travel frei (siehe fleets.md). Schiffe nutzen immer die beste erforschte Stufe, Werte in
[ships.md](ships.md#antriebe-t-295). `ftl_warp` ist Wormhole-Tech-Slug für T-026b.

Kosten Stufe 1 der FTL-Nodes (T-339, Labor Stufe 3): `ftl_warp` 500 IRON_BAR, 150 URANIUM_ORE, 50 TITANIUM_BAR; `ftl_jumpdrive` 300 URANIUM_ORE, 200 TITANIUM_BAR.

**Effizienz (T-295, T-297):** zwei Nodes ohne Stufengrenze, Labor Stufe 2. Nutzen siehe [ships.md](ships.md#antriebe-t-295).

| Node | Voraussetzung | Stufe 1 | Stufe 5 | Stufe 10 | Stufe 20 |
|------|---------------|---------|---------|----------|----------|
| `propulsion_efficiency` | `propulsion_ion` | 20 IRON_BAR, 10 COPPER_ORE | 132, 66 | 1.375, 688 | 151.116, 75.558 |
| `ftl_efficiency` | `ftl_hyperdrive` | 20 IRON_BAR, 10 TITANIUM_ORE, 5 URANIUM_ORE | 132, 66, 33 | 1.375, 688, 344 | 151.116, 75.558, 37.779 |
| Dauer im Labor Stufe 2 | | 13 min | 1,4 h | 15 h | 67 Tage |

**Grenzen in der Praxis:** eine Stufengrenze gibt es nicht, die Kosten überholen aber das Lager. Kosten zählen über alle Planeten,
das Grundlager Lagerhaus fasst 1.333 Barren je Planet: ohne Depots endet es mit 5 Planeten bei Stufe 13, mit 10 bei Stufe 14
(Booster kosten Aufschlag und senken das). Jede Depot-Stufe gibt 666 Barren mehr, Stufe 20 bräuchte rund 217 Depot-Stufen.
Ab etwa Stufe 85 sättigen die Kosten bei `PHP_INT_MAX` und sind nie bezahlbar. Das kleine Uranvorkommen der Heimat
(70.080) reicht für `ftl_efficiency` zusammengerechnet nur bis etwa Stufe 19.

## Fördertechnik (T-301)

`mining_efficiency` (`MiningResearch::NODE`), Voraussetzung `basic_mining`, Labor Stufe 1, ohne Stufengrenze. Alle Minen des Spielers
fördern und alle Schmelzen und Raffinerien verarbeiten (T-302) × (1 + 2 × L / (L + 4)), nie das Dreifache. Wirkung im Tick:
[Minen](resources.md#mining-mechanik-t-002), [Hütten](resources.md#refinement-mechanik-t-003).

| Stufe | 1 | 2 | 3 | 4 | 5 | 10 | 20 |
|-------|---|---|---|---|---|----|----|
| Abbau, Verarbeitung | +40 % | +67 % | +86 % | +100 % | +111 % | +143 % | +167 % |
| IRON_ORE | 100 | 160 | 256 | 410 | 656 | 6.872 | 755.579 |
| COAL | 50 | 80 | 128 | 205 | 328 | 3.436 | 377.790 |
| Dauer im Labor Stufe 1 | 10 min | 16 min | 26 min | 41 min | 1,1 h | 11,5 h | 52 Tage |

Stufe 1 bis 7 passen in den anfänglichen Eisen-Anteil der Heimat mit HQ L1 (55 %, 2.131 Eisenerz, T-364), für Kohle reichen 8 % (344) bis Stufe 5. Darüber muss man umverteilen oder
Bestände mehrerer Planeten nutzen.

## Forschung ohne Stufengrenze (T-297)

`ResearchNode.maxLevel = null` heißt unbegrenzt, `levelGrowth` ist der Faktor je Stufe für Kosten und Dauer
(Standard 2, unbegrenzt `ResearchTree::INFINITE_LEVEL_GROWTH` = 1,6). Kosten sättigen bei `PHP_INT_MAX`, die Dauer bei
`ResearchDurationConfig::MAX_DURATION_SECONDS` (100 Jahre). Regeln für neue Nodes dieser Art: [ADR](../adr/index.md).
Die Nutzenkurve mit frühem Anstieg, `Grenze × L / (L + 4)`, liefert `BenefitCurve::early()` (T-301), genutzt vom Tempo der Antriebe und der Fördertechnik.

## Bauschlange (T-365)

Beide Knoten sind in `ResearchTree` registriert und zählen über `BuildQueueCapCalculator` (Konstanten `WAITING_RESEARCH`, `PARALLEL_RESEARCH`) in die [Bau-Queue](buildings.md#bau-queue-t-365).

| Knoten | Stufen | Wirkung | Voraussetzung | Kosten (Grundwert) | Dauer |
|--------|--------|---------|---------------|--------------------|-------|
| `build_planning` "Bauleitung" | 3 | +1 wartender Bauauftrag je Planet und Stufe (Basis 2) | Metallurgie L1, Eisenhütte L1 | 300 Eisenbarren, 200 Kupfererz | 600 s |
| `parallel_construction` "Parallelbau" | 1 | 2 laufende Bauaufträge je Planet, wartend höchstens 4 | `build_planning` L3 | 4.000 Eisenbarren, 2.000 Silizium | 86.400 s |

Gesamt höchstens 6 Aufträge je Planet (laufend und wartend). Die Voraussetzungen werden beim Start geprüft, wie bei allen Knoten.

## Domain-Exceptions

| Exception | Trigger |
|-----------|---------|
| `ResearchLabMissingException` | Kein wirksames RESEARCH_LAB beim Player |
| `AlreadyResearchingException` | ActiveResearch existiert bereits |
| `ResearchQueueFullException` (T-303) | Schon 3 Forschungen vorgemerkt |
| `ResearchNotQueuedException` (T-303) | Eintrag gibt es nicht oder er gehört einem anderen Spieler |
| `ResearchNodeNotFoundException` | Slug nicht im ResearchTree |
| `MaxLevelReachedException` | targetLevel > node.maxLevel |
| `PrerequisiteNotMetException` | Prereq-Slug nicht auf required Level |
| `InsufficientResearchResourcesException` | Resources über alle Player-Planeten reichen nicht |
| `InvalidLabSelectionException` (T-025c) | Primary/Booster gehört nicht Player, kein ready Lab, Overlap oder Duplikat |
| `LabLevelTooLowException` (T-069) | Effective Lab-Level (Primary + Booster-Decay) liegt unter `node.requiredLabLevel` |

Alle extenden `\DomainException`. Validation vor Mutation — kein State-Change bei Failure.

## RESEARCH_LAB-Building

Cost L1: 200 IRON_ORE + 15 pop (T-251)
Upgrades: (200 IRON_ORE + 100 SILICON + 50 COPPER_ORE) × Kostenfaktor ([buildings.md](buildings.md#buildingtypes), T-364) + 15 pop
Duration: min(90 s × 3^level, 45min × 2^level) (T-311)

`Planet::getResearchLabLevel($now)` Helper liefert höchstes Level eines fertigen
LAB auf dem Planeten. `StartResearchCommandService` aggregiert max über alle
Player-Planeten (Booster-Labs siehe Multi-Lab Opt-In).

## Demo-CLI Integration

- Die Aktion "Forschung" listet alle Knoten mit:
  - Cost + Duration-Preview (live nach maxLab-Level)
  - Aktuelles Level + ✓ MAX wenn ausgereizt
  - Aktive Forschung + Restzeit
- Tick-Forward callt `researchCompletion->runTickForPlayer($player)`; Status
  zeigt `Forschungen fertig: N`
- Demo-Goal #6 "Erste Forschung abschließen" (T-082c-Erweiterung)

## Files

- `src/Research/ValueObject/ResearchId.php` (UUID)
- `src/Research/Model/{ResearchNode,PlayerResearch,ActiveResearch,QueuedResearch}.php`
- `src/Research/Repository/{PlayerResearch,ActiveResearch,QueuedResearch}Repository.php`
- `src/Building/Service/BuildQueueCapCalculator.php` (Plätze der Bauschlange, T-365)
- `src/Research/Service/{ResearchTree,ResearchDurationConfig,StartResearchCommandService,ResearchCompletionService,ResearchQueueService}.php`
- `src/Research/Command/{StartResearch,QueueResearch,RemoveQueuedResearch}Command.php` + Handler
- `src/Research/Exception/*.php` (DomainExceptions)
- `src/Common/Doctrine/Type/ResearchIdType.php`

## Cross-Domain

- **Building/RESEARCH_LAB**: Voraussetzung + Speed-Source
- **Player + Planet**: Player-Aggregat (Research auf Player-Ebene), Planet hält Lab-Building
- **Resource**: Cost wird über alle Player-Planeten aggregiert + abgezogen
- **Demo/Goals**: Demo-Goal #6 + Forschung-Action

## Geplant

- **T-027** Planetologie (Sonden)
- **T-098** Specialist-Tracks
- **T-117** Allianz-Forschung
- Weitere Zweige und das Tree-Design: T-126 bis T-139
