---
title: "Refinement-Multiplikator wird nicht angewendet"
date: 2026-12-24
description: "Kultur- und Planetenbonus wirken nicht auf Refineries"
---

# 241 — Refinement-Multiplikator wird nicht angewendet

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: Game Integrity
- **Domain**: Resource
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Kultur- und Planetenbonus wirken nicht auf Refineries.

## Context

`RefinementProductionProcessor`. Quelle: [Architektur-Review](../../development/architecture-review-2026-12-24.md).

## Decisions

### 2026-12-24 · Wie beim Abbau

Der Multiplikator aus Planet und Kulturzentrum wirkt auf den Ertrag der Refineries wie auf den der Minen; der Einsatz bleibt gleich. (PO)

## Open Questions

None

## Acceptance Criteria

- [x] Zuerst ein Regressionstest, der ohne Fix fehlschlägt: mit Kulturzentrum ist der Refinery-Ertrag gleich wie ohne
- [x] Der Multiplikator wirkt (Test)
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

- 2026-12-27 · qa · pitfall · yieldInTick() haengt an der Tick-Nummer: wer nur an Glueckstakten produzieren laesst (Lagergrenze), verdoppelt die Ausbeute (351).

## Progress Log

- 2026-12-24 09:30 · created as Draft
- 2026-12-24 13:07 · Draft → Ready · refined: bug batch
- 2026-12-27 22:45 · base 2d62cdd, branch wip/340: zusammen mit 340 geliefert (gleicher Prozessor)
- 2026-12-27 22:45 · Ready → In Progress · delivery started with 340
- 2026-12-27 22:57 · In Progress → In QA
- 2026-12-27 23:00 · In QA → In Acceptance · QA pass
- 2026-12-27 23:00 · In Acceptance → Done
