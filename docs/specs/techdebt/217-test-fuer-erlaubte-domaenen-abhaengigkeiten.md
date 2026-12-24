---
title: "Test für erlaubte Domänen-Abhängigkeiten"
date: 2026-12-24
description: "Abhängigkeiten zwischen src-Domänen als Liste festhalten; heutige Zyklen einfrieren, neue schlagen fehl"
---

# 217 — Test für erlaubte Domänen-Abhängigkeiten

## Type, Epic, Domain

- **Type**: TechDebt
- **Epic**: Game Integrity
- **Domain**: Common
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Abhängigkeiten zwischen src-Domänen als Liste festhalten; heutige Zyklen einfrieren, neue schlagen fehl.

## Context

Zyklen zwischen Planet, Building, Ship, Fleet, Research und Battle. Siehe [Architektur-Review](../../development/architecture-review-2026-12-24.md).

## Decisions

Noch keine, wird im Refinement entschieden.

## Open Questions

None

## Acceptance Criteria

- [ ] Ein Test liest die `use`-Zeilen in `src/` und vergleicht mit der erlaubten Liste
- [ ] Eine neue Abhängigkeit oder ein neuer Zyklus schlägt fehl
- [ ] Die Liste darf nur schrumpfen: ungenutzte Einträge schlagen fehl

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
