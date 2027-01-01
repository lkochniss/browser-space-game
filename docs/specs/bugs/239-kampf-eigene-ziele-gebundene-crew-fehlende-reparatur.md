---
title: "Kampf: eigene Ziele, gebundene Crew, fehlende Reparatur"
date: 2026-12-24
description: "Eigene Ziele angreifbar, Crew zerstörter Schiffe bleibt gebunden, Schiffe nicht reparierbar, Flotten im Flug zählen am Start"
---

# 239 — Kampf: eigene Ziele, gebundene Crew, fehlende Reparatur

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: Game Integrity
- **Domain**: Battle
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Eigene Ziele angreifbar, Crew zerstörter Schiffe bleibt gebunden, Schiffe nicht reparierbar, Flotten im Flug zählen am Start.

## Context

`BattleResolver`. Quelle: [Architektur-Review](../../development/architecture-review-2026-12-24.md).

## Decisions

### Umfang (2027-01-01, PO)

Teil des NPC-Pakets, vor den Piratenflotten (User 2026-12-31: erst Kampf spielbar machen). Reparatur von Schiffen und
Erobern von Planeten nicht. Überlebende Schiffe haben nach jedem Kampf wieder volle Hülle: es gibt keine Reparatur,
angeschlagene Schiffe blieben sonst für immer schwach. Verworfen: Schaden bleibt.

### Dev-Modell

sonnet: eine Domäne, drei klar umrissene Fehler.

### Dev-Hinweise

- `StartBattleCommandService::fleetLocation()` nimmt `originPlanet` auch im Flug und kennt den Systemrand (`originRim`, `isAtRim()`) nicht.
- Crew zerstörter Schiffe: `StockLedger::rehomeCrew` kann weniger binden als `Ship::populationAssigned`; nur das wirklich Gebundene freigeben (T-361).
- `BattleResolver::killDead()` löscht Schiffe; auch Ladung, Handelsrouten und leere Flotten bedenken.

## Open Questions

Keine

## Acceptance Criteria

- [x] Ein Angriff auf eine eigene Flotte oder einen eigenen Planeten wird abgelehnt, nichts ändert sich (Test)
- [x] Nach dem Verlust eines Schiffs sind genau die wirklich gebundenen Einwohner nicht mehr gebunden und nicht wieder frei: sie sind tot (Test)
- [x] Eine Flotte im Flug kann weder angreifen noch angegriffen werden (Test)
- [x] Eine Flotte am Systemrand zählt als in diesem System (Test)
- [x] Überlebende Schiffe haben nach dem Kampf volle Hülle (Test)
- [x] Eine Flotte ohne Schiffe wird nach dem Kampf aufgelöst (Test)
- [x] `combat.md` beschreibt die Regeln (Code-Durchsicht)

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Schiffsreparatur, Planeten erobern | eigene Features |
| Kampf in Konsole und Web | 074 |

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/Battle` | je ein Test pro Kriterium, zuerst fehlschlagend |

## Fixtures Needed

Flotte am Rand, Flotte im Flug, Schiff mit nur teilweise gebundener Besatzung.

## Status

`Done`

## Learnings

- 2027-01-01 · dev · pitfall · battles.attacker_fleet_id/defender_fleet_id block deleting a fleet: call BattleRepository::forgetFleet() first; tests need EnforcesForeignKeys
- 2027-01-01 · dev · fit · right: one domain plus fleet
- 2027-01-01 · qa · pitfall · fleets are deleted in 7 places (Battle, Trade, Fleet, ColonyFlight, Colonize): any FK to fleets needs all of them (preRemove listener or onDelete SET NULL)

## Progress Log

- 2026-12-24 09:30 · created as Draft
- 2026-12-31 07:54 · aus 238: UnassignCrewCommand loest einen Captain vom Kampfschiff, danach baut derselbe das naechste; vor einer Oberflaeche dafuer sperren
- 2026-12-31 09:03 · aus 361: faellt durch Verfall eine Stufe, hat ein zerstoerter Geschuetzturm wieder volle HP
- 2027-01-01 11:54 · Draft → Ready · scope set with user, NPC package
- 2027-01-01 11:54 · base be8d784
- 2027-01-01 11:54 · Ready → In Progress · delivery started
- 2027-01-01 12:05 · dev done incl. tests and docs: 3129 green
- 2027-01-01 12:05 · In Progress → In QA
- 2027-01-01 12:07 · In QA → In Acceptance · QA pass
- 2027-01-01 12:07 · In Acceptance → Done · PO accepted; other fleet deletions go into 074
