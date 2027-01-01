---
title: "Planets"
date: 2026-12-31
description: "Ist-Stand: Planets"
---

# Planets

## Aggregat-Struktur

```
Planet (Entity)
├── id (PlanetId, UUID)
├── player (ManyToOne, nullable) — owner
├── solarSystem (ManyToOne, nullable, T-007) — Container-System
├── type (PlanetType, default TERRAN, T-008)
├── size (PlanetSize, default MEDIUM, T-008)
├── population (Embedded VO, T-004)
├── buildings (OneToMany, T-002/T-006/T-009)
├── resources (OneToMany)
└── resourceDeposits (OneToMany)
```

## PlanetType (T-008)

7 Typen mit Wirkung auf Verbrauch, Ertrag der Versorger und Vorkommen.

| Type | W-Verbrauch | F-Verbrauch | Vorkommen |
|------|-------------|-------------|-----------|
| `TERRAN` | 1.0× | 1.0× | IRON_ORE, COAL; klein (⅒): ALUMINUM_ORE, TITANIUM_ORE, URANIUM_ORE |
| `BARREN` | 1.0× | 1.5× | IRON_ORE, COPPER_ORE |
| `ICE` | 0.5× | 1.2× | SILICON, TRITIUM_ORE |
| `GAS_GIANT` | 1.0× | 1.0× | (keine festen Deposits) |
| `OCEAN` | 0.5× | 1.0× | ALUMINUM_ORE, PLASTIC_RESIN |
| `VOLCANIC` | 1.3× | 1.2× | URANIUM_ORE, IRON_ORE, TRITIUM_ORE |
| `DESERT` | 1.5× | 1.5× | SILICON, TITANIUM_ORE |

`PlanetType::getConsumptionMultiplier(ResourceType)` → multipliziert in `PopulationConsumptionProcessor`.
`PlanetType::generateDeposits(PlanetSize)` → liefert finale Deposit-Map (mit Size-Multi).

### Versorgung je Typ (T-338)

| Type | Ertrag Wasser | Ertrag Nahrung | Ertrag Sauerstoff | Sauerstoff-Verbrauch | Einwohner je Versorger Stufe 1 |
|------|---------------|----------------|-------------------|----------------------|-------------------------------|
| `TERRAN` | 100 % | 100 % | 100 % | – | 120 (Wasser, Nahrung) |
| `OCEAN` | 100 % | 100 % | 100 % | – | 120 (Nahrung) |
| `BARREN` | 50 % | 50 % | 50 % | 0.1 | 30 (Sauerstoff) |
| `GAS_GIANT` | 50 % | 25 % | 100 % | 0.1 | 30 (Nahrung) |
| `VOLCANIC` | 50 % | 25 % | 50 % | 0.1 | 25 (Nahrung) |
| `ICE` | 100 % | 25 % | 50 % | 0.1 | 25 (Nahrung) |
| `DESERT` | 25 % | 50 % | 75 % | 0.1 | 20 (Wasser) |

- `getSupplyPercent(ResourceType)`: Anteil des Grundertrags, für alle anderen Rohstoffe 100. Gerechnet in
  [`RenewableProductionConfig`](resources.md#renewable-production-t-097a).
- `hasBreathableAir()`: nur `TERRAN` und `OCEAN`. Auf allen anderen Typen liefert
  `getConsumptionMultiplier(OXYGEN)` 1.0, dort sonst 0.0.
- Die letzte Spalte ist der Stand, auf den eine Kolonie mit je einem Versorger schrumpft, in Klammern das knappste Gut.
- Die Regeln gelten auch für bestehende Kolonien. Alte Spielstände bekommen einmal Sauerstoff
  ([demo.md](demo.md#aufbau-und-schutz-des-spielstands-t-250)).

## PlanetSize (T-008)

| Size | Deposit-Multiplier |
|------|--------------------|
| `TINY` | 0.5 |
| `SMALL` | 0.75 |
| `MEDIUM` | 1.0 |
| `LARGE` | 1.5 |
| `HUGE` | 2.0 |

`PlanetSize::getDepositMultiplier()` skaliert die Mengen aus `PlanetType::getBaseDeposits()` (siehe unten, T-255).

## Generierung

- **Start-Planet:** hard `TERRAN + MEDIUM`. Onboarding-Predictability.
- **Fremde Systeme:** je ein Planet, random Size via `array_rand()`. Garantie (T-369): je Galaxie mindestens eine `OCEAN`-Welt
  (PLASTIC_RESIN) und mindestens eine `ICE`- oder `VOLCANIC`-Welt (TRITIUM_ORE), je in einem eigenen System. Die übrigen Typen
  sind random, die Reihenfolge ist gemischt (`ClaimStartPlanetCommandService::foreignPlanetTypes()`). Nur neue Galaxien,
  bestehende Spielstände bleiben.
- **Unbesiedelte Planeten:** `WildPlanetFactory::create(id, type, size)` legt Planet samt Vorkommen an, für fremde Systeme, die freien
  Planeten des Heimatsystems und den Außencluster.
- **Deposit-Generation:** automatisch via `Type::generateDeposits(Size)` für non-Start-Planets. Erdähnliche Planeten (`TERRAN`) haben zusätzlich kleine Vorkommen ALUMINUM_ORE, TITANIUM_ORE und URANIUM_ORE (T-339, ein Zehntel eines normalen Vorkommens, `PlanetType::getSmallDepositResources()`), aber kein Kunstharz und Tritium. Start-Planet bekommt IRON_ORE, COAL, COPPER_ORE und SILICON in der Menge eines mittelgroßen Planeten, dazu kleine Vorkommen ALUMINUM_ORE und TITANIUM_ORE (T-262) sowie URANIUM_ORE (T-292).

### Außencluster (T-370)

Entsteht mit [Stufe 4 des Sternentors](stargate.md#außencluster-t-370) (`OuterClusterService`).

| Punkt | Regel |
|-------|-------|
| Systeme | 3, je 2 bis 3 Planeten, mit verteilten Umlaufbahnen |
| Größe | `LARGE` oder `HUGE` |
| Typen | zufällig, ohne `GAS_GIANT`. Über alle 3 Systeme mindestens eine `OCEAN`-Welt und eine `ICE`- oder `VOLCANIC`-Welt |
| Besondere Orte | keine: keine Asteroidenfelder, Nebel oder Wurmlöcher |
| Besitz | alle unbesiedelt. Kein Spielstart legt eine Heimat hinein |

## Laufzeit der Vorkommen (T-255)

`ResourceProductionConfig::getDepositAmount(R)` = Basisförderung je Tick × 350.400. Das gilt für MEDIUM,
die Größe multipliziert (TINY 0.5 bis HUGE 2.0). Ein Tick sind 15 Minuten, ein Jahr 35.040 Ticks.

| Mine (MEDIUM, ohne Boni) | Laufzeit |
|--------------------------|----------|
| Stufe 1 | 10 Jahre |
| Stufe 5 | 2 Jahre |
| Stufe 20 | ein halbes Jahr |

Die kleinen Vorkommen des Start-Planeten (`getSmallDepositAmount(R)`, T-262) sind Basisförderung × 35.040,
ein Zehntel: Mine Stufe 5 fördert 0,2 Jahre. Wer mehr braucht, muss expandieren.

**Kleine Vorkommen erdähnlicher Planeten (T-339):** dieselbe Menge (Basisförderung × 35.040 × Größenfaktor), je Erz eins. Ihren Anteil am Schüttgutlager beschreibt [buildings.md](buildings.md#schüttgut-aufteilen-t-357). Altstände bekommen sie beim Laden einmalig, siehe [demo.md](demo.md).

**Uran auf dem Startplaneten (T-292):** 70.080 URANIUM_ORE, damit `ftl_hyperdrive` (80) vom Start aus erforschbar ist. Der
Startanteil ist 7 %, im Lager der Heimat mit HQ L1 217 Stück (T-364). Das reicht
auch für `ftl_warp` (150). Platz: Der ganze Weg passt mit
HQ-Ausbauten auf den Startplaneten. Spielstände von vorher bekommen das Vorkommen beim Laden, genau einmal (die Zeile bleibt
auch leer bestehen).

Mining-Boni und mehrere Minen verkürzen die Laufzeit. Bestehende Spielstände behalten ihre Mengen.
Asteroidenfelder: [poi.md](poi.md#asteroidfield-t-020).

## Umlaufbahn (T-333)

`Planet.orbit` (nullable), 1 ist die innerste, 7 die äußerste (`PlanetOrbitService::ORBITS`). Sie bestimmt nur den
[Weg zum Systemrand](fleets.md#abschnitte-und-systemrand-t-333).

- Heimatplanet: immer Bahn 5 (`HOME_ORBIT`), für alle Spieler gleich
- Andere: zufällige, je System möglichst verschiedene Bahn; wer eine hat, behält sie
- Vergabe beim Anlegen der Galaxie, für alte Spielstände beim Laden bzw. per Migration. NULL zählt als Bahn 4

## Pop-Cap

`Planet::BASE_POPULATION_CAP = 100`. Per-Planet-Type-Cap noch nicht implementiert (Folge: TINY=50, HUGE=200 etc.).

`recalculatePopulationCap(?$now)`:
- Auto-getriggert in `addBuilding(building, ?$now)`
- Explizit von `UpgradeBuildingCommandService` nach `setLevel++`
- T-062/T-236: Cap zählt pro Gebäude `getEffectiveLevel($now)` (Neubau nichts, Ausbau die alte Stufe)
- Ein sinkender Cap kürzt die Bevölkerung nicht, siehe [population.md](population.md#operationen)

## Boni-System (T-063)

Type-spezifische Boni × Size-Faktor → Effective Multiplier.
Formel: `multiplier = max(0, 1 + typeBonus × sizeFactor)` (Construction: `max(0.1, …)`).
sizeFactor = `PlanetSize::getDepositMultiplier()`.

### Mining-Boni (Type → Resource)

| Type | Mining-Boni |
|------|-------------|
| `TERRAN` | neutral |
| `BARREN` | +0.5 IRON_ORE, +0.5 COPPER_ORE |
| `DESERT` | +1.0 SILICON, +0.5 TITANIUM_ORE |
| `ICE` | +0.5 SILICON |
| `VOLCANIC` | +1.0 URANIUM_ORE, +0.5 IRON_ORE |
| `OCEAN` | +0.5 ALUMINUM_ORE |
| `GAS_GIANT` | -1.0 alle (= multi 0, kein Mining) |

Auf Planeten im Außencluster multipliziert `getEffectiveMiningMultiplier()` zusätzlich mit 1,5
([resources.md](resources.md#mining-mechanik-t-002)).

### Pop-Growth-Boni

| Type | Bonus |
|------|-------|
| `TERRAN` | +0.2 |
| `OCEAN` | +0.1 |
| `BARREN` | -0.1 |
| `VOLCANIC` | -0.1 |
| `DESERT` | -0.2 |
| `ICE` | -0.3 |
| `GAS_GIANT` | -0.5 |

### Construction-Speed-Boni

| Type | Bonus | Wirkt auf |
|------|-------|-----------|
| `BARREN` | +0.2 | Mines |

Andere Types: 0 (Tuning-Punkt).

### Refinement-Boni

Heute alle Types 0 (Tuning-Punkt für späteres Balancing). Ein Wert würde im `RefinementProductionProcessor` auf den Ertrag wirken,
nicht auf den Einsatz (T-241).

### Effective-Multiplier-Helper auf Planet

- `getEffectiveMiningMultiplier(ResourceType)`
- `getEffectiveRefinementMultiplier(ResourceType)`
- `getEffectivePopGrowthMultiplier()`
- `getEffectiveConstructionSpeedMultiplier(BuildingType)`

## Heimat-Planet (T-081)

`Planet::isHomePlanet` Flag wird beim `ClaimStartPlanetCommandService`
automatisch für den Start-Planeten auf `true` gesetzt. Foundation-only —
die Anti-Crush-Effekte (Pop-Loss-Cap, Resource-Vault, Shield-Cooldown,
Building-Damage-Cap, Sensor-Pre-Attack-Warning) sind in T-187 ausgelagert
(warten auf T-103 Battle / T-080 Loot / T-068 Defense / T-161 Notif).

Backfill via Migration `Version20260622000004`: pro Player den ersten
Planeten (`ORDER BY id ASC`) als Heimat markieren.

`Planet::markAsHome()` ist idempotent. Per-Player-Uniqueness (1 Heimat pro
Player) wird heute auf Application-Layer durchgesetzt; harte DB-Constraint
folgt mit T-187, wenn das "Heimat verlegen"-Pattern entschieden ist.

T-189 Abandon-Mechanik liest `isHomePlanet` als Block-Bedingung (Q3).

## Ruine (T-361)

Stirbt eine Kolonie aus, wird sie beim nächsten Welt-Tick zur Ruine. Der Besitz geht an niemanden: `Player::losePlanet()`, der Planet zählt nicht zum Planetenlimit. Die Heimat wird nie Ruine. Ablauf in `ColonyRuinService` (`ruined_at`, `ruin_days` am Planeten), Flags und Schema siehe [persistence.md](persistence.md#migrations).

| Punkt | Regel |
|-------|-------|
| Aussterben | `abandon()`: Bauaufträge enden ohne Rückgabe (`Building::abandonJob()`, Ausbau fällt auf die alte Stufe), unfertige Schiffe und Sonden fallen weg, Schiffe ohne Flotte kommen in eine angedockte Flotte, Besatzungen ziehen heim, Handelsrouten pausieren mit `PLANET_LOST`, der Gouverneur kehrt in den Kader zurück. Das System bleibt beim alten Besitzer erkundet (`SystemExplorationService::markExplored()`). Fertige, gestartete Sonden bleiben |
| Verfall | `decayAll()` im Welt-Tick, vor Bergung und Handel. Zählung in vollen Tagen seit `ruined_at` (`getRuinAge()`, `countRuinDay()`), ein großer Sprung ergibt also denselben Stand wie viele kleine |
| Tag 1 bis 7 | unverändert (`GRACE_DAYS`) |
| Ab Tag 8, je voller Tag | Bestand minus 5 % vom Rest (`STOCK_LOSS_PERCENT`, `StockLedger::decayStocks()`), Gebäudezustand minus 10 Punkte (`CONDITION_LOSS`, `Building::decay()`). Bei 0 sinkt die Stufe um 1, der Zustand beginnt bei 100. Stufe 1 entfällt |
| Ohne Inhalt | Keine Gebäude und kein Bestand: `endRuin()`, der Planet ist danach ein gewöhnlicher freier Planet |
| Kapazitäten | Lagerkapazität und Einwohnergrenze hängen nicht am Zustand |
| Neubesiedlung | `assertMayResettle()` (erkundetes System, Planetenlimit mit Kolonieflügen auf dem Hinweg), dann `settle()`: Besitz, `endRuin()`, Stellen zurück. Gilt für Kolonieschiffe und abgesetzte Passagiere. Der alte Besitzer hat keinen Vorzug |
| Alte Spielstände | Die Migration `Version20261231000001` und das Nachrüsten beim Laden (`abandonExtinctColonies()`) machen leere Kolonien einmal zu Ruinen, der Verfall zählt ab dann |

Verwandt: [Gebäude](buildings.md#zustand-t-361), [Bevölkerung](population.md#ausgestorbene-kolonie-t-361), [Flotten](fleets.md#ruine-t-361).

## Planet-Cap pro Player (T-101)

Anti-Steamroller-Mechanik: jeder Player hat ein Maximum an Planeten.

```
cap = min(HARD_CAP=10, BASE_CAP=5 + logistics_1.level + Sternentor Stufe 1)
```

| Logistics-Level | Effective Cap |
|-----------------|---------------|
| 0 (default)     | 5             |
| 1               | 6             |
| 2               | 7             |
| 3 (current max) | 8             |
| 4+ (future T-136) | bis zu 10   |

Die Tabelle gilt ohne Sternentor. Die fertige [Stufe 1](stargate.md#stufen) gibt 1 Platz dazu (höchstens 9 mit heutiger Forschung).

`PlayerPlanetCapCalculator::compute($player)` liefert das aktuelle Cap.
`ColonizePlanetCommandService` lehnt Planeten in nicht erkundeten Systemen ab (`SystemNotExploredException`, T-363). Außerdem wirft er `PlanetCapReachedException` wenn
`currentUsage >= cap`, eigene Kolonieschiffe auf dem Hinweg zählen mit (T-294); bei Ankunft wird erneut geprüft. Heimat-Planet wird gleich gewertet (kein Sonder-Slot).

**Abandon-Mechanik** (Slot freigeben durch Aufgabe) ist in T-189 ausgelagert
(Draft mit Open Questions zu Resource-Reset/Cooldown/Heimat-Schutz).

## Strategic-Building-Helper

Pro Strategic-Building bietet Planet einen Level-Helper, der die höchste wirksame Stufe liefert (`getEffectiveLevel($now)`: Neubau 0, im Ausbau die alte Stufe,
siehe [buildings.md](buildings.md#bauprozess-t-009--t-062)):

| Method | Building | Konsument |
|--------|----------|-----------|
| `getShipyardLevel($now)` / `hasShipyard($now)` | SHIPYARD (T-011) | Schiffsbau (ships.md) |
| `getProbeLabLevel($now)` / `hasProbeLab($now)` | PROBE_LAB (T-013) | Sondenbau (probes.md) |
| `getTelescopeLevel($now)` | TELESCOPE (T-018) | TelescopeDiscoveryService (discovery.md) |
| `getResearchLabLevel($now)` | RESEARCH_LAB (T-025) | StartResearchCommandService (research.md) |

## Files

- `src/Planet/Model/Planet.php` (Entity)
- `src/Planet/Model/Population.php` (Embedded VO)
- `src/Planet/ValueObject/PlanetId.php`
- `src/Planet/ValueObject/PlanetType.php` (T-008)
- `src/Planet/ValueObject/PlanetSize.php` (T-008)
- `src/Planet/Service/ClaimStartPlanetCommandService.php` (Galaxy + Start-Planet)
- `src/Planet/Service/GeneratePlanetCommandService.php` (heute redundant — Folge-TechDebt)
- `src/Planet/Service/ColonizePlanetCommandService.php` (T-014 + T-101 Cap)
- `src/Planet/Service/ColonyFlightService.php` (T-294 Ankunft, Umkehr, Abbruch)
- `src/Planet/Service/PlayerPlanetCapCalculator.php` (T-101)
- `src/Planet/Repository/PlanetRepository.php`
- `src/SolarSystem/Service/PlanetOrbitService.php` (T-333)
- `src/Planet/Service/WildPlanetFactory.php` (T-370), `src/SolarSystem/Service/OuterClusterService.php` (T-370)
