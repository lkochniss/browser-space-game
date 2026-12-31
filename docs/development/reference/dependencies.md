---
title: "Abhängigkeiten der Domänen"
date: 2026-12-31
description: "Wer wen benutzt, aus den use-Zeilen in src/"
---

# Abhängigkeiten der Domänen

Stand 2026-12-28, `Stargate` ergänzt 2026-12-31, aus den `use`-Zeilen. Die Domänen sind nicht streng geschichtet, viele Abhängigkeiten laufen in beide
Richtungen (`Planet` ⇄ `Building`, `Ship` ⇄ `Fleet`).

| Domäne | benutzt |
|--------|---------|
| `Battle` | Common, Crew, Fleet, Planet, Player, Ship, SolarSystem, Trade |
| `Building` | Common, Planet, Player, Research, Resource, Tick |
| `Common` | Battle, Building, Crew, Discovery, Faction, Fleet, Governor, POI, Planet, Player, Probe, Research, Resource, Ship, SolarSystem, Stargate, Trade |
| `Controller` | Building, Common, Crew, Demo, Fleet, GameState, Governor, Planet, Player, Research, Resource, Ship, SolarSystem, Stargate, Tick, Trade |
| `Crew` | Common, Player, Resource, Ship |
| `DataFixtures` | POI, Planet, Resource, SolarSystem |
| `Demo` | Building, Common, Discovery, Faction, Fleet, GameState, Governor, POI, Planet, Player, Probe, Research, Resource, Ship, SolarSystem, Stargate, Tick |
| `Discovery` | Common, Planet, Player, SolarSystem |
| `Faction` | Common, Player |
| `Fleet` | Common, POI, Planet, Player, Research, Resource, Ship, SolarSystem, Stargate, Tick |
| `GameState` | Building, Common, Crew, Discovery, Fleet, Governor, Planet, Player, Probe, Research, Resource, Ship, SolarSystem, Stargate, Tick, Trade |
| `Governor` | Building, Common, Crew, Fleet, GameState, Planet, Player, Resource, Ship, Trade |
| `POI` | Common, Player, Resource, Ship, SolarSystem |
| `Planet` | Building, Common, Crew, Discovery, Fleet, POI, Player, Research, Resource, Ship, SolarSystem, Stargate, Trade |
| `Player` | Common, Planet |
| `Probe` | Common, Discovery, Planet, Player, Resource, SolarSystem |
| `Research` | Building, Common, Fleet, Planet, Player, Resource |
| `Resource` | Building, Common, POI, Planet, Player, Research, Ship |
| `Ship` | Common, Crew, Fleet, POI, Planet, Player, Research, Resource, SolarSystem, Stargate, Tick |
| `Simulation` | Common, GameState, Player, Tick |
| `SolarSystem` | Common, Discovery, POI, Planet, Player |
| `Stargate` | Common, Planet, Player, Resource, Ship, SolarSystem |
| `Tick` | Building, Common, Crew, Discovery, Fleet, GameState, Governor, Planet, Player, Research, Resource, Ship, Stargate, Trade |
| `Trade` | Common, Fleet, Planet, Player, Research, Resource, Ship, Tick |

## Regeln, die sich daraus nicht ablesen lassen

- Bestände ändert nur `Resource\Service\StockLedger`.
- `Tick\Service\WorldTickService` ruft die globalen Services (Flüge, Forschung, Training, Teleskop, Handel, Gouverneure) je Tick.
  Die Reihenfolge der Tick-Processors steht in [tick.md](tick.md#tick-reihenfolge-ist-stand).
- Bau-, Ausbau-, Abbruch- und Abriss-Services benutzen `Tick` für den Bauabschluss ohne Tick.
- `GameState` liest nur (Status, Vorschau, Ablehnungstexte), Web und Konsole bauen darauf.
- Aggregate: `Player` 1:n `Planet`, `Planet` 1:n `Building`, `Resource`, `ResourceDeposit` (cascade, orphanRemoval), `Population`
  eingebettet.
