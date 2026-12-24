---
title: "Tick-Reihenfolge ist alphabetisch statt fachlich"
date: 2026-12-24
description: "Verbrauch läuft vor Produktion, Refining vor Mining"
---

# 223 — Tick-Reihenfolge ist alphabetisch statt fachlich

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: Game Integrity
- **Domain**: Tick
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Verbrauch läuft vor Produktion, Refining vor Mining.

## Context

Nachgestellt mit `debug:container --tag=app.tick_processor`: keine Prioritäten. Quelle: [Architektur-Review](../../development/architecture-review-2026-12-24.md).

## Decisions

### 2026-12-24 · Teil der Demo

Wird mit dem Demo-Block geliefert. (User)

## Open Questions

None

## Acceptance Criteria

- [x] Zuerst ein Regressionstest, der ohne Fix fehlschlägt: die Reihenfolge aus dem echten Container weicht von Renewables, Mining, Refining, Bevölkerung, Schiffsversorgung, Recycling ab
- [x] Die Reihenfolge ist explizit gesetzt und [tick.md](../../development/reference/tick.md) angepasst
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

- 2026-12-24 · dev · gap · PlayerStartUpScenario verdrahtet eigene Prozessorliste (ohne Renewables, ShipSupply, Recycling).
- 2026-12-24 · dev · fit · easy: sieben Attribute
- 2026-12-24 · tester · aha · Randomizer im Test-Container vor dem ersten TickEngine-get ersetzen macht Recycling deterministisch; Planet::getResource() wirft ohne Zeile, Ausgaberohstoffe mit 0 anlegen.
- 2026-12-24 · tester · fit · easy: drei Engine-Szenarien
- 2026-12-24 · qa · fit · easy: Attribute und Tests

## Progress Log

- 2026-12-24 09:30 · created as Draft
- 2026-12-24 10:57 · Draft → Ready · refined with user: demo block
- 2026-12-24 11:15 · base 5db42e2, dev in worktree
- 2026-12-24 11:15 · Ready → In Progress · delivery started
- 2026-12-24 11:16 · dev done: explicit priorities, order test from real container
- 2026-12-24 11:18 · In Progress → In QA
- 2026-12-24 11:19 · In QA → In Acceptance · QA pass: 800 tests
- 2026-12-24 11:19 · In Acceptance → Done
