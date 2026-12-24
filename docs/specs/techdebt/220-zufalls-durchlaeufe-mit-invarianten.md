---
title: "Zufalls-Durchläufe mit Invarianten"
date: 2026-12-24
description: "Automatische Konsolen-Durchläufe mit Seed, die nach jeder Aktion Invarianten prüfen und bei Verstoß den Seed melden"
---

# 220 — Zufalls-Durchläufe mit Invarianten

## Type, Epic, Domain

- **Type**: TechDebt
- **Epic**: Game Integrity
- **Domain**: Demo
- **Blocked By**: 198, 199
- **Dev Model**: opus

## Summary

Automatische Konsolen-Durchläufe mit Seed, die nach jeder Aktion Invarianten prüfen und bei Verstoß den Seed melden.

## Context

Loopholes entstehen aus Kombinationen. Siehe [Architektur-Review](../../development/architecture-review-2026-12-24.md), Punkt 6.

## Decisions

Noch keine, wird im Refinement entschieden.

## Open Questions

None

## Acceptance Criteria

- [ ] Nach jeder Aktion und jedem Tick: kein Bestand negativ, Lager und Bevölkerung innerhalb der Grenzen, kein Tick bricht ab
- [ ] Ohne Produktion wächst die Summe aus Beständen, Gebäudewert und Fracht nie
- [ ] Ein Fehlschlag nennt Seed und Aktionsfolge und ist damit wiederholbar
- [ ] Ein kurzer Lauf ist Teil der Testsuite, ein langer per Command startbar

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
