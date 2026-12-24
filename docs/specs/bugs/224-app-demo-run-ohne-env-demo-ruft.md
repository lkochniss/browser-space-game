---
title: "app:demo:run ohne --env=demo ruft sich endlos selbst auf"
date: 2026-12-24
description: "Der Auto-Switch aus T-168 startet Prozess um Prozess"
---

# 224 — app:demo:run ohne --env=demo ruft sich endlos selbst auf

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: Game Integrity
- **Domain**: Demo
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Der Auto-Switch aus T-168 startet Prozess um Prozess.

## Context

Nachgestellt im Container ohne TTY: über 160 Unterprozesse in 20 Sekunden. Vermutung: `.env` überschreibt `APP_ENV` im Kindprozess. Quelle: [Architektur-Review](../../development/architecture-review-2026-12-24.md).

## Decisions

Noch keine, wird im Refinement entschieden.

## Open Questions

None

## Acceptance Criteria

- [ ] Zuerst ein Regressionstest, der ohne Fix fehlschlägt: ein Start ohne `--env` startet mehr als einen Unterprozess
- [ ] `app:demo:run` ohne Optionen läuft in der Demo-Umgebung, mit höchstens einem Unterprozess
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
