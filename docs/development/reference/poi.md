---
title: "POIs (Points of Interest)"
date: 2027-01-01
description: "Ist-Stand: POIs (Points of Interest)"
---

# POIs (Points of Interest)

## STI-Foundation (T-019)

Single-Table-Inheritance auf Tabelle `pois`. Discriminator-Column `type`.

| Discriminator | Class | Ticket | Zweck |
|---------------|-------|--------|-------|
| `asteroid_field` | `AsteroidField` | T-020 ✓ | Endliche Erz-Vorkommen, Salvage-Target |
| `debris_field` | `DebrisField` | T-021 ✓ | Trümmer-Aggregat, Salvage-Target → Recycling |
| `nebula` | `Nebula` | T-022 ✓ | Stealth (concealmentLevel 1-10) |
| `wormhole` | `Wormhole` | T-085 ✓ | Bidirektionales Pair (twin), tech-locked |
| `station` | `SpaceStation` | T-023 ✓ | Pop + Storage + Cargo, max 1/System |
| `pirate_nest` | `PirateNest` | T-074 ✓ | Festes Ziel für Kampfflotten |
| `unknown_fleet` | (Stub→T-075) | offen | NPC-Pirate-Fleets |
| `black_hole` | (Stub→T-086) | offen | — |

## SalvageableField-Interface (T-021)

Gemeinsame Extract-API für `AsteroidField` + `DebrisField`:

```
getSolarSystem(): SolarSystem
getAmount(ResourceType): int
getContents(): array<string,int>
setAmount(ResourceType, int): void
extract(ResourceType, int): int   // returns taken (≤ amount, ≤ available)
getTotalAmount(): int
isEmpty(): bool
```

`SalvageProcessor` + `StartSalvageCommandService` checken `instanceof SalvageableField`,
nicht mehr nur `AsteroidField`.

## AsteroidField (T-020)

- Map `asteroid_contents: array<ResourceType-value, int>` als JSON
- Nur **FINITE-Resources** (Erze) erlaubt
- Galaxy-Init: 0-2 pro System, 1-3 zufällige Erze, je 200.000-500.000 Einheiten (T-255)
- Bergungsrate: **5 je Minute** (`AsteroidField::SALVAGE_RATE_PER_MINUTE`, T-406). Ein Bergungsschiff braucht je Erz
  in Startfeldern 28 bis 69 Tage Spielzeit, ein Feld mit drei Erzen bis etwa 7 Monate
- Neu entstandene Felder haben 20.000-500.000 je Erz, siehe [Neuentstehen](#neuentstehen-t-406)

## DebrisField (T-021)

- Map `debris_contents: array<ResourceType-value, int>` als JSON
- Nur **DEBRIS** (DEBRIS_LOW/MEDIUM/HIGH) und **REFINED** (Beute aus Piratennestern) erlaubt
- Spawn-Quellen: WorldFixture (Sol-Gamma 8/4/1),
  Demo-Galaxy-Garantie, Schlachten: je Schlacht höchstens ein eigenes Feld mit dem Schrott zerstörter Schiffe und der
  Beute eines besiegten Nests ([combat.md](combat.md#schrott-t-396), T-396)
- Bergungsrate: **50 je Minute** (`DebrisField::SALVAGE_RATE_PER_MINUTE`, T-406). Trümmerfelder kommen nach dem Leerräumen nicht wieder
- Leer geborgene Felder löscht der `SalvageProcessor`. `ObjectLabel::contents()` nennt den Inhalt für Konsole und Meldungen

## PirateNest (T-074)

- `nest_strength` (`NestStrength`: `weak`, `strong`) bestimmt Hülle, Schaden, Beute und Schrott, Werte in
  [combat.md](combat.md#piratennester-t-074)
- `nest_returns_at`: Spielzeit der Rückkehr nach einem Sieg, `NULL` = nie besiegt. `isStanding($now)`. Die Zeile bleibt, auch
  wenn das Nest besiegt ist
- `PirateNestPlacement`: 2 schwache beim Anlegen der Galaxie (Heimat und das nächste andere System), 1 starkes je System beim
  Öffnen eines Außenclusters. Höchstens ein Nest je System
- Alte Demo-Spielstände: Fehlt die Spalte `nest_strength`, legt `DemoSession` beim Laden Spalten und Nester gemeinsam an.
  Die Migration `Version20270101000002` legt nur die Spalten an. `WorldFixture` enthält keine Nester

## Nebula (T-022)

- `concealmentLevel: 1-10` Stat. Effekt-Hooks später (T-018 Detection, T-103 Battle-Modifier)
- Galaxy-Init: 30%-Chance pro System, Concealment 3-9

## Wormhole (T-085)

- `twin: ?Wormhole` (OneToOne self-reference) — bidirektional via `pairWith()` idempotent gepairt
- `requiredTechSlug: ?string` (T-026 FTL-Tier-2 Lock)
- Galaxy-Init: 1 Pair/Galaxy, Demo-Garantie pairt Heimat-System ↔ Asteroid-System

## SpaceStation (T-023)

- `status: ACTIVE | ABANDONED` (T-185 later)
- Owner-Player + eigene Pop + Storage + Cargo
- Max 1/System

### Build-Path soft-deprecated (T-174, Lost-Tech-Lore)

`BuildSpaceStationCommand` wirft nur noch `StationConstructionDeprecatedException`.
Stations sind nicht baubar — die Tech ist im Universum verschollen. Quellen:

- **Galaxy-Bootstrap-Spawn** (T-175, Draft): pirate-owned + ABANDONED Spawns
- **Claim-ABANDONED** (T-185, Draft): Player nimmt ABANDONED über
- **Combat-Capture** (T-176, Draft): Player kämpft Pirate-owned ab

Command/Handler/Service-Klassen bleiben als Stub bestehen bis T-175 deployt ist;
danach kann der ganze Build-Path hart entfernt werden.

## Neuentstehen (T-406)

Ein Asteroidenfeld, das der `SalvageProcessor` leer räumt, wird vorgemerkt (`FieldRespawnService::schedule()`). Das alte
Feld ist danach gelöscht, der Eintrag liegt in `field_respawns` (Id des alten Felds, Fälligkeit, System des alten Felds).

| Regel | Wert |
|-------|------|
| Fälligkeit | 14 bis 28 Tage Spielzeit nach dem Leerräumen, Zufall je Feld |
| Ziel | anderes System desselben Clusters mit weniger als zwei Asteroidenfeldern, zufällig; gibt es keins, dasselbe System |
| Inhalt | 1 bis 3 verschiedene Erze zu je 20.000 bis 500.000 |
| Name | `Asteroid Belt #n`, die niedrigste freie Nummer im Ziel-System |
| Trümmerfelder | kein Neuentstehen |

- Läuft im Welt-Tick vor der Bergung (`WorldTickService`, nach dem Ruinenverfall, siehe [tick.md](tick.md#welt-ticks-t-209)). Ein Feld, das
  in diesem Tick fällig wird, sehen Bergung und Pendelschiffe schon in diesem Tick
- Der Zufall kommt aus dem Seed des Ticks, je Feld mit eigenem Scope. Gleiche Welt ergibt gleiche Felder
- Felder, die vor T-406 leer geräumt wurden, kommen nicht zurück. Alte Spielstände bekommen die Tabelle beim Laden
  (Migration in [persistence.md](persistence.md))

## Files

- `src/POI/Model/Poi.php` (STI-Base, DiscriminatorMap)
- `src/POI/Model/SalvageableField.php` (Interface, T-021)
- `src/POI/Model/{AsteroidField,DebrisField,Nebula,Wormhole,SpaceStation,PirateNest}.php`
- `src/POI/Repository/PoiRepository.php` (`findBySolarSystem`, `findAll`)
- `src/POI/ValueObject/{PoiId,PoiType,StationStatus,NestStrength}.php`
- `src/POI/Service/PirateNestPlacement.php`
- `src/POI/Service/FieldRespawnService.php` (Vormerken und Neuentstehen, T-406)
- `src/POI/Model/FieldRespawn.php`, `src/POI/Repository/FieldRespawnRepository.php` (Tabelle `field_respawns`, T-406)
- `migrations/Version20270102000002.php` (T-406)

## Cross-Domain

- **SolarSystem**: Poi.solarSystem ManyToOne (FK), `SolarSystem.addPoi`
- **Ship/Salvage**: SalvageableField-Targets (Asteroid + Debris)
- **Discovery (T-018/T-087)**: aktuell zeigt Galaxie alle POIs in erkundeten Systemen (T-363) — POI-Discovery kommt mit T-087 separat

## Geplant

- **T-075** UnknownFleet-POI als NPC-Pirate-Encounter-Container
- **T-086** BlackHole-POI mit eigenen Mechaniken
