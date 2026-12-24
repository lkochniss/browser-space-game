---
title: "Nummerierte Welt-Ticks mit Nachholen"
date: 2026-12-24
description: "advanceTo(now) verarbeitet jeden fälligen Tick genau einmal, chronologisch, mit fester Processor-Reihenfolge"
---

# 209 — Nummerierte Welt-Ticks mit Nachholen

## Type, Epic, Domain

- **Type**: TechDebt
- **Epic**: Time Core
- **Domain**: Tick
- **Blocked By**: 199
- **Dev Model**: opus

## Summary

advanceTo(now) verarbeitet jeden fälligen Tick genau einmal, chronologisch, mit fester Processor-Reihenfolge.

## Context

Heute ist ein Aufruf ein Tick. Zielmodell im [Architektur-Review](../../development/architecture-review-2026-12-24.md) (Abschnitt Zeitmodell).

## Decisions

### 2026-12-24 · Keine Teil-Ticks

Ein vor der Tick-Grenze fertiges Gebäude liefert den vollen Ertrag dieses Ticks. Verworfen: anteiliger Ertrag, weil er schwer vorhersehbar ist. (User)

## Open Questions

Keine

## Acceptance Criteria

- [x] `1 × 24 h` vorspulen ergibt denselben Zustand wie `96 × 15 min` (Test)
- [x] Zweimal `advanceTo` mit derselben Zeit ändert nichts (Test)
- [x] Jeder Tick hat eine Nummer, wird in eigener Transaktion verarbeitet und nach Abbruch nachgeholt (Test)
- [x] Die Reihenfolge Renewables, Mining, Refining, Bevölkerung, Schiffsversorgung, Recycling wird aus dem echten Container geprüft
- [x] `app:simulate` stellt die Zeit vor dem Tick vor, nicht danach (`PlayerStartUpScenario`)
- [x] Zufall leitet sich aus Welt-Seed und Tick-Nummer ab (Test: gleicher Lauf, gleiches Ergebnis)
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

- 2026-12-24 · dev · pitfall · Tick-Dienste nie selbst die Uhr lesen lassen; Tickzeit ist Sekundenende (.999999), da die DB keine Mikrosekunden hält.
- 2026-12-24 · dev · pitfall · Nach langem advance() hungern geparkte Testschiffe: nur bis arrivedAt vorspulen.
- 2026-12-24 · dev · fit · right: opus angemessen
- 2026-12-24 · qa · pitfall · Sortieren nach Zufalls-UUID ist je Spielstand fest, je Testlauf zufällig: planetenübergreifende Effekte wackeln; ein grüner Lauf zeigt es nicht.
- 2026-12-24 · dev · pitfall · Lange Sprünge mit Debug messen: Doctrine-Query-Log sprengt sonst 128 MB. Processor für alle Planeten nacheinander, nicht Planet für Planet.
- 2026-12-24 · qa · fit · right: Nacharbeit nötig, opus passend

## Progress Log

- 2026-12-24 09:30 · created as Draft
- 2026-12-24 17:00 · Draft → Ready · needed for playthroughs over several days
- 2026-12-24 17:00 · base e9b0467
- 2026-12-24 17:00 · Ready → In Progress · delivery started, lean mode
- 2026-12-24 17:10 · In Progress → In QA · dev done, 1213 green
- 2026-12-24 17:17 · REJECTED by qa (1/2) · Planetenreihenfolge nach Zufalls-UUID macht Ergebnis und Test nicht deterministisch; Claim schützt nicht vor veralteten Objekten
- 2026-12-24 17:17 · In QA → In Progress · rework loop 1/2
- 2026-12-24 17:25 · In Progress → In QA · rework done, 1219 green
- 2026-12-24 17:29 · In QA → In Acceptance · QA pass: 1219 tests, 6 runs
- 2026-12-24 17:29 · In Acceptance → Done
