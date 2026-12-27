---
title: "Kleine Anlagen stehen bei jeder Stromknappheit still; Seed-Test ist flaky"
date: 2026-12-27
description: "RefinementProductionProcessor rundet output x Stufe x Stromanteil ab, eine Anlage mit 1 Einheit je Tick liefert dann nichts. Zudem faellt WorldTickServiceTest::test_chance_depends_only_on_seed_and_tick in rund 1 % der Laeufe."
---

# 344 — Kleine Anlagen stehen bei jeder Stromknappheit still; Seed-Test ist flaky

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: Tick
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Eine Raffinerie mit 1 Einheit je Tick liefert bei Stromanteil unter 100 % nichts. Seit 339 sind Titanbarren für Warp nötig, damit trifft es den Fortschritt.

## Repro Steps

1. Raffinerie Stufe 1 bei 98 % Strom.
2. Ticks laufen lassen.
3. Kein Barren entsteht.

## Expected vs Actual

Erwartet: anteiliger Ausstoß über die Ticks verteilt. Tatsächlich: nichts.

## Root Cause

Abrunden vor der Verteilung.

## Decisions

### 2026-12-27 · Anteilig
Der Stromanteil wirkt wie die Arbeiterquote über `unitsInTick()` (PO). Der Seed-Test vergleicht gegen mehrere Seeds.

## Open Questions

None

## Acceptance Criteria

- [x] Zuerst ein Test, der ohne die Änderung fehlschlägt.
- [x] Eine Raffinerie mit 1 Einheit je Tick liefert bei 50 % Strom in 4 Ticks 2 Einheiten und verbraucht den Einsatz dazu (Test).
- [x] Der Seed-Test vergleicht mindestens drei Seeds und verlangt, dass einer abweicht (Test, 200 Läufe ohne Fehlschlag).
- [x] Volle Suite grün; Referenzseite beschreibt den Stand.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Strom für Recycling | eigene Entscheidung |

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

Planet mit Raffinerie und Stromanteil 50 %.

## Status

`Done`

## Learnings

- 2026-12-27 · dev · pitfall · Neue Produzenten: alle Drosselungen in TickLength::unitsInTick(), nie vorher abrunden (Minen und Raffinerien hatten beide den Fehler).
- 2026-12-27 · dev · fit · right: klein, zwei Prozessoren
- 2026-12-27 · qa · aha · Neue Tests gegen alten Code: src/ ins Scratchpad kopieren, alte Dateien per git show einsetzen, read-only ueber /var/www/html/src mounten; halfPoweredPlanet() gibt exakt 50 % Strom.
- 2026-12-27 · qa · fit · right: klein

## Progress Log

- 2026-12-27 17:55 · created as Draft
- 2026-12-27 18:35 · Draft → Ready · clear bug, blocks titanium bars
- 2026-12-27 18:49 · base 6e983dd, branch wip/344
- 2026-12-27 18:49 · Ready → In Progress · delivery started
- 2026-12-27 19:08 · PO: Minen haben denselben Fehler, mit im Ticket (Titel: kleine Anlagen).
- 2026-12-27 19:08 · In Progress → In QA
- 2026-12-27 19:16 · In QA → In Acceptance · QA pass: 2041 PHP, 42 JS
- 2026-12-27 19:16 · In Acceptance → Done
