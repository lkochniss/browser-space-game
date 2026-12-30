---
title: "Kolonisation ignoriert den Ort des Schiffs"
date: 2026-12-24
description: "B7: am Ziel unmöglich, vom Heimatplaneten aus sofort und ohne System- oder Erkundungsprüfung"
---

# 230 — Kolonisation ignoriert den Ort des Schiffs

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: Game Integrity
- **Domain**: Planet
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

B7: am Ziel unmöglich, vom Heimatplaneten aus sofort und ohne System- oder Erkundungsprüfung.

## Context

`ColonizePlanetCommandService`. Quelle: [Architektur-Review](../../development/architecture-review-2026-12-24.md).

## Decisions

### 2026-12-24 · Nur Ankunft

Kolonisieren geht nur mit dem Schiff am Ziel; eine Sondenpflicht kommt erst mit dem Ausbau der Erkundung. Verworfen: sofort Pflicht. (User)

## Open Questions

None

## Acceptance Criteria

- [ ] Zuerst ein Regressionstest, der ohne Fix fehlschlägt: kolonisieren vom Heimatplaneten aus gelingt für einen Planeten in einem anderen System
- [ ] Kolonisieren geht nur, wenn das Schiff am Ziel ist (Test)
- [ ] Jede Ablehnung ändert keinen Zustand (Test)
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

`In Progress`

## Progress Log

- 2026-12-24 09:30 · created as Draft
- 2026-12-24 13:07 · Draft → Ready · refined: bug batch
- 2026-12-30 11:50 · base 6d11c5f
- 2026-12-30 11:50 · Ready → In Progress · delivery started
