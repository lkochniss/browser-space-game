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

Noch keine, wird im Refinement entschieden.

## Open Questions

None

## Acceptance Criteria

- [ ] Zuerst ein Regressionstest, der ohne Fix fehlschlägt: ein HUB-Ausbau bei voller Bevölkerung verringert die Gesamtzahl
- [ ] Kein Ausbau oder Bau verringert die Bevölkerung (Test)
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
