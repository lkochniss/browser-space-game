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

### 2026-12-24 · Einzelfahrt und volles Ziel

Fortsetzen ändert die Art der Route nicht. Bei vollem Ziel wartet die Route mit der restlichen Fracht an Bord. (PO)

## Open Questions

None

## Acceptance Criteria

- [x] Zuerst ein Regressionstest, der ohne Fix fehlschlägt: eine pausierte Einzelfahrt fährt nach dem Fortsetzen endlos
- [x] Bei vollem Ziel bleibt die Fracht an Bord, bis Platz ist (Test)
- [x] Volle Testsuite grün
- [x] Wiki-Notiz unter `docs/wiki/` und technische Referenzseite beschreiben das geänderte Verhalten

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

`Done`

## Learnings

- 2026-12-27 · po · pitfall · Neue Spalte an trade_routes: immer DemoSession::ADDED_TRADE_ROUTE_COLUMNS samt Test, sonst laden alte Demo-Staende nicht.
- 2026-12-27 · dev · fit · right: klein
- 2026-12-27 · qa · pitfall · Wiederholtes Teilentladen ohne Raumhafen rundet je Aufruf: CargoLanding::wholeLots() nutzen.
- 2026-12-27 · qa · fit · right: klein

## Progress Log

- 2026-12-24 09:30 · created as Draft
- 2026-12-24 13:07 · Draft → Ready · refined: bug batch
- 2026-12-27 19:16 · base 0be25d9, branch wip/240
- 2026-12-27 19:16 · Ready → In Progress · delivery started
- 2026-12-27 19:23 · In Progress → In QA
- 2026-12-27 19:28 · In QA → In Acceptance · QA pass, two should-fix done: 2051 PHP, 42 JS
- 2026-12-27 19:28 · In Acceptance → Done
