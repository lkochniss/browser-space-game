---
title: "Referenz"
date: 2026-12-31
description: "Ist-Stand: Referenz"
---

# Referenz

Index aller Domain-Docs. Reflektiert was implementiert ist (Done-Tickets), nicht
Vision. Die Spielersicht samt Geplantem steht im [Spiel-Wiki](../../wiki/index.md).

| File | Domain | Summary |
|------|--------|---------|
| [persistence.md](persistence.md) | (cross) | Doctrine ORM Mapping, UUID-Types, Aggregate-Pattern, Repos, Migrations, Test-Setup |
| [resources.md](resources.md) | Resource | 24 ResourceTypes (FINITE, RENEWABLE, REFINED, DEBRIS), Mining, Refinement, SoftCap |
| [population.md](population.md) | Planet | Population-VO (total/assigned/cap), Operations, Invarianten, Hydration-Caveat |
| [planets.md](planets.md) | Planet | Aggregat, PlanetType (7), PlanetSize (5), Generierung, Pop-Cap |
| [buildings.md](buildings.md) | Building | 41 BuildingTypes, Cost/Duration-Config, Bauprozess, Storage-Cap, Tick-Reihenfolge |
| [ships.md](ships.md) | Ship | 7 ShipTypes + 15 Combat-Klassen, Bau (Shipyard-Gate), Tank und Reichweite, Cargo, Salvage (polymorph, Pendeln), Colonize |
| [crew.md](crew.md) | Crew | Captain und Gouverneur, Akademie/Officer-Quarters, Wallclock-Training, XP-Level-Up, Assign, Permadeath |
| [stargate.md](stargate.md) | Stargate | Sternentor: Stufen 1 bis 4, Einliefern von der Heimat, Boni, Außencluster (T-279, T-370) |
| [governor.md](governor.md) | Governor | T-348 Gouverneure: Amt, Baureihenfolge im Welt-Tick, Überschuss-Routen, Lieferaufgaben (T-349), Bericht |
| [combat.md](combat.md) | Battle | Battle-Resolver (vom Spiel aus noch nicht auslösbar): Round-Engine, Captain-Stats + Permadeath, Planet-Defense-Konsum |
| [trade.md](trade.md) | Trade | T-110 Auto-Transport-Routes, füllen das Ziel auf (T-341) — Fixed-Route + Single-Trip + State-Machine |
| [fleets.md](fleets.md) | Fleet | DOCKED ↔ IN_TRANSIT, Create/Move/Disband, FleetArrivalService (Tick-Resolver), Travel-Speed |
| [poi.md](poi.md) | POI | STI-Foundation + 5 Subtypes (Asteroid/Debris/Nebula/Wormhole/Station), SalvageableField-Interface |
| [probes.md](probes.md) | Probe | Systemsonde: bauen, losschicken, Ankunft erkundet (T-363); Orbital und Tiefenscan nicht baubar |
| [tick.md](tick.md) | Tick | Nummerierte Welt-Ticks mit Nachholen, TickEngine, 8 Processors + globale Tick-Services, Reihenfolge |
| [discovery.md](discovery.md) | Discovery | Entdeckt (Teleskop) und erkundet (Systemsonde), Zielprüfung, Altstand-Umstellung (T-018, T-363) |
| [research.md](research.md) | Research | Forschung in Echtzeit, Forschungslabor, Warteschlange, Antriebe und Freischaltungen |
| [factions.md](factions.md) | Faction | NPC-Faction-Foundation + Reputation-Service; aktuell nicht aktiv konsumiert |
| [player.md](player.md) | Player | Player-Aggregat + Galaxy-Bootstrap (ClaimStartPlanet), Init-Konstanten |
| [demo.md](demo.md) | Demo | Interactive Sandbox-CLI `app:demo:run` + Web-Startseite `/` (T-034) + Demo-Goals + Time-Travel |
| [ADR](../adr/index.md) | (meta) | Architektur-Decisions log |
| [dependencies.md](dependencies.md) | (meta) | Cross-Domain Dependency-Graph |
| [glossary.md](glossary.md) | (meta) | Begriffs-Definitionen |

## Nur angelegt, ohne Wirkung im Spiel

Code und Tests gibt es, aber weder Web noch Konsole erreichen eine Wirkung: Kampf gegen Flotten und Planeten samt
Verteidigungsgebäuden, Kampfschiffe außer Fregatte Mk I, Fraktionen und Ruf, Herkunfts-Boni, Raumstationen, Nebel, `TEMPLE`.

## Domains in `src/`

| Ordner | Doku |
|--------|------|
| `Battle/` | [combat.md](combat.md) |
| `Building/` | [buildings.md](buildings.md) |
| `Common/` | [persistence.md](persistence.md), [tick.md](tick.md) |
| `Controller/` | Web: `HomeController` (`/`), `BuildingController`, `TimeController`, `ResearchController` (`/research`), `FleetController` (`/fleets`), `GalaxyController` (`/galaxy`), `TradeController` (`/trade`), `GovernorController` (`/crew`), `StargateController` (`/stargate`), `DemoController` (`/demo/reset`), siehe [demo.md](demo.md) und [Guideline](../frontend-guideline.md) |
| `Crew/` | [crew.md](crew.md) |
| `DataFixtures/` | [persistence.md](persistence.md) |
| `Demo/` | [demo.md](demo.md) |
| `Discovery/` | [discovery.md](discovery.md) |
| `Faction/` | [factions.md](factions.md) |
| `Fleet/` | [fleets.md](fleets.md) |
| `Governor/` | [governor.md](governor.md) |
| `GameState/`, `Tick/` | [tick.md](tick.md) |
| `Planet/`, `SolarSystem/` | [planets.md](planets.md), [population.md](population.md) |
| `Player/` | [player.md](player.md) |
| `POI/` | [poi.md](poi.md) |
| `Probe/` | [probes.md](probes.md) |
| `Research/` | [research.md](research.md) |
| `Resource/` | [resources.md](resources.md) |
| `Ship/` | [ships.md](ships.md) |
| `Stargate/` | [stargate.md](stargate.md) |
| `Simulation/` | `app:simulate <Szenario>`, ein Test-Szenario |
| `Trade/` | [trade.md](trade.md) |
