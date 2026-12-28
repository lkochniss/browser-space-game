---
title: "Ein gebundenes Schiff kann im Kampf nicht entfernt werden"
date: 2026-12-27
description: "trade_routes.bound_ship_id ist Pflichtfeld; zerstoert BattleResolver das Schiff, schlaegt das vermutlich fehl (noch nicht aus dem Spiel erreichbar)."
---

# 347 — Ein gebundenes Schiff kann im Kampf nicht entfernt werden

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: Trade
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Kampf und Koloniegründung entfernen Schiffe, auf die eine auch beendete Handelsroute noch zeigt. Mit geprüften Fremdschlüsseln schlägt der Tick fehl und die Welt bleibt stehen.

## Repro Steps

1. Route anlegen und beenden (bei Kampf: aktive Route).
2. Das Schiff zur Koloniegründung nutzen oder im Kampf verlieren.
3. Die Routenzeile zeigt auf ein gelöschtes Schiff.

## Expected vs Actual

Erwartet: Route wird mit dem Schiff aufgelöst. Tatsächlich: verwaiste Pflichtreferenz.

## Root Cause

`trade_routes.bound_ship_id` ist Pflicht; `TradeRouteRepository::findByShip()` überspringt beendete Routen; `BattleResolver` und `ColonyFlightService` löschen das Schiff.

## Decisions

### 2026-12-27 · Route geht mit dem Schiff
(PO) Wer ein Schiff löscht, löscht seine Routen an einer gemeinsamen Stelle. Erst prüfen, was 341 schon erledigt hat.

### Dev-Modell
sonnet.

## Open Questions

None

## Acceptance Criteria

- [x] Zuerst ein Test mit eingeschalteten Fremdschlüsseln, der ohne die Änderung fehlschlägt.
- [x] Koloniegründung mit einem Schiff, das eine beendete Route hatte, gelingt (Test).
- [x] Ein im Kampf zerstörtes Schiff mit aktiver Route verschwindet samt Route, der Tick läuft durch (Test).
- [x] Volle Suite grün; Referenz beschreibt den Stand.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Kampf im Spiel erreichbar machen | eigene Tickets |

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

SQLite mit `PRAGMA foreign_keys=ON`.

## Status

`Done`

## Learnings

- 2026-12-28 · dev · pitfall · SQLite in Tests prueft keine Fremdschluessel: tests/Integration/EnforcesForeignKeys nutzen, wenn Entitaeten geloescht werden.
- 2026-12-28 · dev · fit · right: ein Aufruf plus Tests
- 2026-12-28 · qa · fit · easy: ein Aufruf

## Progress Log

- 2026-12-27 19:38 · created as Draft
- 2026-12-27 19:55 · Auch Koloniegruendung entfernt ein Schiff (ColonyFlightService) mit beendeter Route.
- 2026-12-27 20:14 · Draft → Ready · refined by PO
- 2026-12-27 20:26 · Aus 341: BattleResolver ca. Zeile 191 loescht Schiffe ohne ihre Routen; TradeRouteRepository::removeOf() nutzen.
- 2026-12-28 02:13 · base 9ab07b2, branch wip/347
- 2026-12-28 02:13 · Ready → In Progress · delivery started
- 2026-12-28 02:21 · In Progress → In QA
- 2026-12-28 02:24 · In QA → In Acceptance · QA pass: 2491 PHP, 42 JS
- 2026-12-28 02:24 · In Acceptance → Done
