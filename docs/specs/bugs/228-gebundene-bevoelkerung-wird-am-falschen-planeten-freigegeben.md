---
title: "Gebundene Bevölkerung wird am falschen Planeten freigegeben"
date: 2026-12-24
description: "B4: verhungerte Schiffe und Kolonisation buchen am Liegeplatz, der Tick scheitert dauerhaft"
---

# 228 — Gebundene Bevölkerung wird am falschen Planeten freigegeben

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: Game Integrity
- **Domain**: Ship
- **Blocked By**: 213
- **Dev Model**: sonnet

## Summary

B4: verhungerte Schiffe und Kolonisation buchen am Liegeplatz, der Tick scheitert dauerhaft.

## Context

`ShipSupplyProcessor` 94–102, `ColonizePlanetCommandService` 98. Quelle: [Architektur-Review](../../development/architecture-review-2026-12-24.md).

## Decisions

Noch keine, wird im Refinement entschieden.

## Open Questions

None

## Acceptance Criteria

- [ ] Zuerst ein Regressionstest, der ohne Fix fehlschlägt: ein fern vom Heimatplaneten verhungertes Schiff lässt den Tick werfen
- [ ] Die Bevölkerung wird am Heimatplaneten abgezogen (Test)
- [ ] Volle Testsuite grün
- [ ] Wiki-Notiz unter `docs/wiki/` und technische Referenzseite beschreiben das geänderte Verhalten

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

`Won't Fix`

## Progress Log

- 2026-12-24 09:30 · created as Draft
- 2026-12-31 21:53 · Draft → Won't Fix · bereits erledigt durch T-213/T-287 (StockLedgerTest, StockBookingE2ETest)
