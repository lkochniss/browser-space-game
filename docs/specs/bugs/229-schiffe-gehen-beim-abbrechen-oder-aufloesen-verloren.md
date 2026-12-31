---
title: "Schiffe gehen beim Abbrechen oder Auflösen verloren"
date: 2026-12-24
description: "B5/B6: Route im Flug abbrechen verliert das Schiff, Auflösen an fremdem Planeten strandet es"
---

# 229 — Schiffe gehen beim Abbrechen oder Auflösen verloren

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: Game Integrity
- **Domain**: Fleet
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

B5/B6: Route im Flug abbrechen verliert das Schiff, Auflösen an fremdem Planeten strandet es.

## Context

Trade-Route- und Fleet-Services. Quelle: [Architektur-Review](../../development/architecture-review-2026-12-24.md).

## Decisions

Noch keine, wird im Refinement entschieden.

## Open Questions

None

## Acceptance Criteria

- [ ] Zuerst ein Regressionstest, der ohne Fix fehlschlägt: nach Abbruch einer Route im Flug ist das Schiff keinem Ort zugeordnet
- [ ] Auflösen an fremdem oder freiem Planeten ist entweder abgelehnt oder das Schiff bleibt steuerbar (Test)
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

`Won't Fix`

## Progress Log

- 2026-12-24 09:30 · created as Draft
- 2026-12-31 21:53 · Draft → Won't Fix · bereits erledigt durch T-335/T-290/T-312
