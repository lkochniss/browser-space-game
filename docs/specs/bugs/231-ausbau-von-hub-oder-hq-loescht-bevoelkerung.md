---
title: "Ausbau von HUB oder HQ löscht Bevölkerung"
date: 2026-12-24
description: "B8: während des Ausbaus sinkt die Obergrenze und die Bevölkerung wird gekappt"
---

# 231 — Ausbau von HUB oder HQ löscht Bevölkerung

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: Game Integrity
- **Domain**: Planet
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

B8: während des Ausbaus sinkt die Obergrenze und die Bevölkerung wird gekappt.

## Context

`Population` 98–109. Quelle: [Architektur-Review](../../development/architecture-review-2026-12-24.md).

## Decisions

### 2026-12-24 · Bevölkerung bleibt

Sinkt die Obergrenze durch einen Ausbau, bleibt die vorhandene Bevölkerung erhalten und wächst nur nicht weiter. Dass das alte Level beim Ausbau weiterarbeitet, ist T-214 und nicht Teil dieses Tickets.

## Open Questions

None

## Acceptance Criteria

- [x] Zuerst ein Regressionstest, der ohne Fix fehlschlägt: ein HUB-Ausbau bei voller Bevölkerung verringert die Gesamtzahl
- [x] Kein Ausbau oder Bau verringert die Bevölkerung (Test)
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

- 2026-12-24 · dev · aha · total > cap ist jetzt ein gültiger Zustand: cap - total immer mit max(0, …).
- 2026-12-24 · dev · pitfall · UnloadCargoCommandService entlädt alle Personen, auch wenn grow() nur einen Teil nimmt: sie gehen verloren.
- 2026-12-24 · dev · fit · right: grow neben setCap
- 2026-12-24 · tester · pitfall · Terran-Planeten haben +0,2 Wachstumsbonus; Mangel-Fixtures so wählen, dass die Überlebenden über dem Cap bleiben.
- 2026-12-24 · tester · fit · right: eine Testdatei
- 2026-12-24 · qa · fit · right: Verbraucher prüfen

## Progress Log

- 2026-12-24 09:30 · created as Draft
- 2026-12-24 10:57 · Draft → Ready · refined with user: demo block
- 2026-12-24 11:17 · base 56b805a, dev in worktree
- 2026-12-24 11:17 · Ready → In Progress · delivery started
- 2026-12-24 11:21 · dev done: setCap keeps population, grow never shrinks
- 2026-12-24 11:23 · In Progress → In QA
- 2026-12-24 11:24 · In QA → In Acceptance · QA pass: 813 tests
- 2026-12-24 11:24 · In Acceptance → Done
