---
title: "Handelnder Spieler und Besitzprüfung in jedem Command"
date: 2026-12-24
description: "Jeder Command trägt die Spieler-ID und prüft Besitz; Ship und Probe bekommen einen Besitzer (schließt E8)"
---

# 211 — Handelnder Spieler und Besitzprüfung in jedem Command

## Type, Epic, Domain

- **Type**: TechDebt
- **Epic**: Architecture
- **Domain**: Common
- **Blocked By**: 198
- **Dev Model**: opus

## Summary

Jeder Command trägt die Spieler-ID und prüft Besitz; Ship und Probe bekommen einen Besitzer (schließt E8).

## Context

Commands nehmen fremde IDs an, fremde Schiffe können an deinem Planeten laden. Grundlage für Multiuser. Siehe [Architektur-Review](../../development/architecture-review-2026-12-24.md), Punkt 2.

## Decisions

Noch keine, wird im Refinement entschieden.

## Open Questions

None

## Acceptance Criteria

- [ ] Zuerst ein Regressionstest, der ohne Fix fehlschlägt: ein fremdes Schiff lädt Rohstoffe von deinem Planeten
- [ ] Jeder Command in `src/*/Command/` hat eine handelnde Spieler-ID (ein Test prüft alle Klassen)
- [ ] Jeder Command mit fremder Planeten-, Schiff-, Flotten- oder Gebäude-ID wird abgelehnt (Test je Command)
- [ ] `Ship` und `Probe` haben einen Besitzer, Migration füllt bestehende Daten
- [ ] Jede Ablehnung ändert keinen Zustand (Test)

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|
| PHPUnit je AC | siehe ACs |

## Fixtures Needed

Werden im Refinement festgelegt.

## Status

`Draft`

## Progress Log

- 2026-12-24 09:30 · created as Draft
