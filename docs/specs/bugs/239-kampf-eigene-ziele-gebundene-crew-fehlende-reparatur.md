---
title: "Kampf: eigene Ziele, gebundene Crew, fehlende Reparatur"
date: 2026-12-24
description: "Eigene Ziele angreifbar, Crew zerstörter Schiffe bleibt gebunden, Schiffe nicht reparierbar, Flotten im Flug zählen am Start"
---

# 239 — Kampf: eigene Ziele, gebundene Crew, fehlende Reparatur

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: Game Integrity
- **Domain**: Battle
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Eigene Ziele angreifbar, Crew zerstörter Schiffe bleibt gebunden, Schiffe nicht reparierbar, Flotten im Flug zählen am Start.

## Context

`BattleResolver`. Quelle: [Architektur-Review](../../development/architecture-review-2026-12-24.md).

## Decisions

Noch keine, wird im Refinement entschieden.

## Open Questions

- Sollen Schiffe reparierbar sein und Planeten eroberbar? Empfehlung: beides als eigene Features nach der Demo.

## Acceptance Criteria

- [ ] Zuerst ein Regressionstest, der ohne Fix fehlschlägt: ein Angriff auf den eigenen Planeten ist möglich
- [ ] Crew zerstörter Schiffe zählt nicht mehr (Test)
- [ ] Flotten im Flug nehmen nicht am Kampf am Startort teil (Test)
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
- 2026-12-31 07:54 · aus 238: UnassignCrewCommand loest einen Captain vom Kampfschiff, danach baut derselbe das naechste; vor einer Oberflaeche dafuer sperren
- 2026-12-31 09:03 · aus 361: faellt durch Verfall eine Stufe, hat ein zerstoerter Geschuetzturm wieder volle HP
