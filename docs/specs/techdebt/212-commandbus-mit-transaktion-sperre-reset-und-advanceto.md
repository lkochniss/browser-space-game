---
title: "CommandBus mit Transaktion, Sperre, Reset und advanceTo"
date: 2026-12-24
description: "Jede Spieleraktion läuft nach advanceTo in einer Transaktion unter einer Welt-Sperre, der EntityManager wird nach Fehlern zurückgesetzt"
---

# 212 — CommandBus mit Transaktion, Sperre, Reset und advanceTo

## Type, Epic, Domain

- **Type**: TechDebt
- **Epic**: Architecture
- **Domain**: Common
- **Blocked By**: 209, 211
- **Dev Model**: opus

## Summary

Jede Spieleraktion läuft nach advanceTo in einer Transaktion unter einer Welt-Sperre, der EntityManager wird nach Fehlern zurückgesetzt.

## Context

Heute bleiben nach Fehlern halbe Änderungen im EntityManager. Siehe [Architektur-Review](../../development/architecture-review-2026-12-24.md).

## Decisions

Noch keine, wird im Refinement entschieden.

## Open Questions

None

## Acceptance Criteria

- [ ] Zuerst ein Regressionstest, der ohne Fix fehlschlägt: ein Command wirft nach einer Teiländerung, der nächste Flush speichert sie mit
- [ ] Vor jedem Command läuft `advanceTo(now)` unter derselben Sperre (Test)
- [ ] Zwei parallele Aktionen auf denselben Bestand buchen ihn nicht doppelt ab (Test)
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
