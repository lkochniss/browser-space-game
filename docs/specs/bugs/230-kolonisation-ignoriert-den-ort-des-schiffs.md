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

`In QA`

## Learnings

- 2026-12-30 · dev · aha · use App\Tests\Tick\WorldSnapshots gives dump(), a full-database 'nothing changed' assertion.
- 2026-12-30 · dev · aha · To show a test fails without a fix, mount a mutated file over the original with docker compose run -v copy:/var/www/html/src/...:ro; the working tree stays untouched.
- 2026-12-30 · dev · gap · Ticket 230 (2026-12-24) was never re-checked after T-294 and T-363 had fixed it.
- 2026-12-30 · dev · fit · right: no production change, only tests and docs

## Progress Log

- 2026-12-24 09:30 · created as Draft
- 2026-12-24 13:07 · Draft → Ready · refined: bug batch
- 2026-12-30 11:50 · base 6d11c5f
- 2026-12-30 11:50 · Ready → In Progress · delivery started
- 2026-12-30 12:01 · dev done: already fixed by T-294/T-363, added tests and docs (tester/doc-writer not needed); 2793 green
- 2026-12-30 12:01 · In Progress → In QA
