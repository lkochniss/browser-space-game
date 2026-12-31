---
title: "074 — Pirat-Encounter-Spawn"
date: 2026-12-24
description: "Pirat-Random-Encounters in Systemen, Threat-skaliert"
---

# T-074 Pirat-Encounter-Spawn

- **Type**: Feature
- **Epic**: NPC Factions
- **Domain**: Faction
- **Blocked By**: T-073, T-007, T-017
- **Effort**: L
- **Depends on**: T-073 (Faction-Foundation), T-007 (SolarSystem), T-017 (Flotte)
- **Blocks**: T-077 (World-Boss), T-099 (Threat-Skalierung)

## Beschreibung
Pirat-Flotten spawnen passiv in Systemen. Random-Encounter beim Spieler-Schiff-Bewegung oder als statisches POI in Systemen.

PvE-Quelle: Combat ohne andere Spieler. Loot + Reputation-Gain (Pirate-Faction sinkt, Imperium-Faction steigt — aber Pirate ist always-hostile, Tier bleibt HOSTILE).

## Acceptance Criteria
- [ ] PirateEncounter-Entity (Position System+Coords, FleetComposition, expiresAt)
- [ ] Spawn-Service: pro Tick X% Chance pro System für Pirat-Spawn (System-Level/Spieler-Score abhängig)
- [ ] Pirat-Flotte ist mit `factionId = pirate_consortium` markiert
- [ ] Spieler-Schiff-Movement durchquert System mit Pirat → triggert Encounter (auto-attack)
- [ ] Encounter-Resolution via T-103 Battle-Engine
- [ ] Loot bei Sieg: T-080 Loot-Tabelle (vorausgesetzt T-080 done)
- [ ] Pirat-Flotte despawnt nach 7 Tagen wenn nicht engaged

## Affected Tests
- tests/Faction/Service/PirateEncounterSpawnTest.php
- tests/Battle/Service/PirateEncounterResolutionTest.php (sobald T-103 ready)

## Fixtures Needed
Yes — Test-Systems, Player-Score-Setup

## Notes
- Spawn-Rate: Bubble-Phase 0% (T-150), nach Bubble graduell hoch
- Pirat-Stärke skaliert mit Player-Score (T-099)
- Bewegung-Schiff-Detection auch via Sensor-Array (T-068) — Vorwarnzeit

## Status

`Draft`

## Decisions

### 2026-12-31 · Angriffe nur draussen

NPCs greifen von sich aus nur in Aussenclustern an (Schiffe und Kolonien, mit Vorwarnung). In Startclustern greift nur
der Spieler an. Verworfen: nie; überall. (User)

### 2026-12-31 · Reihenfolge

Erst Kampf spielbar machen (208, 239), dann Piratenflotten (074), dann Piratenstationen und -planeten (175, 176, 374).
Starke Gegner in den Aussenclustern (370), daheim nur schwache. (User)

