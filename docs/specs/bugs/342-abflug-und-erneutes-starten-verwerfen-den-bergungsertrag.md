---
title: "Abflug und erneutes Starten verwerfen den Bergungsertrag seit dem letzten Tick"
date: 2026-12-27
description: "Wie 281, aber beim Abflug mit MoveFleet und bei erneutem StartSalvage; der Docblock verspricht dort eine Idempotenz, die fehlt."
---

# 342 — Abflug und erneutes Starten verwerfen den Bergungsertrag seit dem letzten Tick

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: Ship
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Wie 281: Abflug (MoveFleet) und erneuter `StartSalvage` verwerfen den Bergungsertrag seit dem letzten Tick.

## Repro Steps

1. Bergung starten, 10 Minuten warten.
2. Flotte abfliegen lassen oder Bergung erneut starten.
3. Der Ertrag der 10 Minuten fehlt.

## Expected vs Actual

Erwartet: Der Ertrag bis jetzt wird gutgeschrieben. Tatsächlich: Er verfällt.

## Root Cause

Nur Stopp ruft `settle()`.

## Decisions

### 2026-12-27 · Wie Stopp
Beide Wege rechnen vorher ab; erneuter Start auf dasselbe Ziel ändert nichts (PO).

## Open Questions

None

## Acceptance Criteria

- [x] Zuerst Tests, die ohne die Änderung fehlschlagen.
- [x] Abflug 10 Minuten nach Start schreibt den Ertrag gut und verbraucht den Vorrat wie ein Stopp (Test).
- [x] Erneuter Start auf dasselbe Ziel ändert nichts, auf ein anderes rechnet er vorher ab (Test).
- [x] Ein Test simuliert einen parallelen Tick beim Stopp und beweist, dass nichts doppelt gebucht wird (schlägt ohne refresh fehl).
- [x] Volle Suite grün; Referenz und Wiki beschreiben den Stand.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Verteilung auf gemeinsamen Feldern | Mehrspieler, später |

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

Wie in SalvageCommandTest.

## Status

`Done`

## Learnings

- 2026-12-27 · dev · pitfall · continueRoute und retreat verwarfen den Ertrag auch; Exception in wrapInTransaction schliesst den EntityManager, daher erst pruefen, dann abrechnen.
- 2026-12-27 · dev · fit · right: Tankreihenfolge und Ablehnungen
- 2026-12-27 · qa · pitfall · FleetRouteService::launch() ist auch die Wiederholschleife wartender Flotten: jede Nebenwirkung vor fillForDeparture wiederholt sich je Tick.
- 2026-12-27 · qa · fit · hard: Wartende Flotten im Welt-Tick
- 2026-12-27 · dev · pitfall · clone Ship teilt das ShipCargo-Embeddable: Probelaeufe ueber Ship::detachedCopy(); em->refresh in fremd gerufenen Services erst nach flush.
- 2026-12-27 · dev · fit · hard: Projektion bis Routensuche und Vorschau
- 2026-12-27 · qa · aha · Altes src/ gegen neue Tests: git archive ins Scratchpad und als /var/www/html mounten (vendor read-only dazu).
- 2026-12-27 · qa · fit · hard: Tick, Vorschau, Flush/Refresh

## Progress Log

- 2026-12-27 16:58 · created as Draft
- 2026-12-27 17:04 · Draft → Ready · clear bug, same class as 281
- 2026-12-27 17:58 · base 40e4ff6, branch wip/342
- 2026-12-27 17:58 · Ready → In Progress · delivery started
- 2026-12-27 18:02 · In Progress → In QA
- 2026-12-27 18:06 · REJECTED by qa (1/2) · Wartende Flotte mit Berger: jeder Abflugversuch rechnet ab und zieht Tankvorrat, obwohl der Abflug scheitert
- 2026-12-27 18:06 · In QA → In Progress · rework loop 1/2
- 2026-12-27 18:11 · In Progress → In QA
- 2026-12-27 18:14 · In QA → In Acceptance · QA pass: 2028 PHP, 42 JS
- 2026-12-27 18:14 · In Acceptance → Done
