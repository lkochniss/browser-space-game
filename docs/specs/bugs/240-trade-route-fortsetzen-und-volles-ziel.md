---
title: "Trade-Route: Fortsetzen und volles Ziel"
date: 2026-12-24
description: "Eine fortgesetzte Einzelfahrt wird zur Dauerroute, bei vollem Ziel wartet die Route nicht"
---

# 240 — Trade-Route: Fortsetzen und volles Ziel

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: Game Integrity
- **Domain**: Trade
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Eine fortgesetzte Einzelfahrt wird zur Dauerroute, bei vollem Ziel wartet die Route nicht.

## Context

`TradeRouteProcessor`, Resume-Service. Quelle: [Architektur-Review](../../development/architecture-review-2026-12-24.md).

## Decisions

Noch keine, wird im Refinement entschieden.

## Open Questions

None

## Acceptance Criteria

- [ ] Zuerst ein Regressionstest, der ohne Fix fehlschlägt: eine pausierte Einzelfahrt fährt nach dem Fortsetzen endlos
- [ ] Bei vollem Ziel bleibt die Fracht an Bord, bis Platz ist (Test)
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

`Draft`

## Progress Log

- 2026-12-24 09:30 · created as Draft
