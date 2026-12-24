---
title: "Echtzeit-Aufträge mit Fälligkeit"
date: 2026-12-24
description: "Bau, Flug, Forschung, Training und Salvage als Aufträge, die ab Fälligkeit wirken und genau einmal verarbeitet werden"
---

# 210 — Echtzeit-Aufträge mit Fälligkeit

## Type, Epic, Domain

- **Type**: TechDebt
- **Epic**: Time Core
- **Domain**: Tick
- **Blocked By**: 209
- **Dev Model**: opus

## Summary

Bau, Flug, Forschung, Training und Salvage als Aufträge, die ab Fälligkeit wirken und genau einmal verarbeitet werden.

## Context

Heute prüft jeder Service selbst `finishedAt <= now`. Zielmodell im [Architektur-Review](../../development/architecture-review-2026-12-24.md).

## Decisions

Noch keine, wird im Refinement entschieden.

## Open Questions

None

## Acceptance Criteria

- [ ] Fertigstellung 1 s vor, genau auf und 1 s nach einer Tick-Grenze ist je getestet
- [ ] Bei gleicher Zeit wird der Auftrag vor dem Tick verarbeitet (Test)
- [ ] Bauabschluss ist ein Auftrag, `ConstructionCompletionProcessor` entfällt
- [ ] Salvage schreibt Gesamtmenge minus bereits Gutgeschriebenes gut: viele kleine Schritte ergeben dasselbe wie ein großer (Test)
- [ ] Jeder Auftrag wird genau einmal verarbeitet, auch bei doppeltem `advanceTo` (Test)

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
