---
title: "Konsole behält halbe Änderungen und verschluckt Fehler"
date: 2026-12-24
description: "catch Throwable im Menü-Loop, der EntityManager behält den halben Zustand"
---

# 242 — Konsole behält halbe Änderungen und verschluckt Fehler

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: Game Integrity
- **Domain**: Demo
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

catch Throwable im Menü-Loop, der EntityManager behält den halben Zustand.

## Context

`InteractiveDemoCommand`. Quelle: [Architektur-Review](../../development/architecture-review-2026-12-24.md).

## Decisions

### 2026-12-24 · Verwerfen bei Fehler

Nach einem Fehler werden alle nicht gespeicherten Änderungen verworfen. (PO)

## Open Questions

None

## Acceptance Criteria

- [x] Zuerst ein Regressionstest, der ohne Fix fehlschlägt: nach einer fehlgeschlagenen Aktion wird eine Teiländerung beim nächsten Flush gespeichert
- [x] Nach einem Fehler entspricht der Zustand dem vor der Aktion (Test)
- [x] Unerwartete Fehler zeigen Klasse und Stelle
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

- 2026-12-24 · dev · pitfall · clear() reicht nicht: ein Rollback in wrapInTransaction schließt den EntityManager, dann resetManager().
- 2026-12-24 · dev · fit · right: Sparmodus
- 2026-12-24 · qa · fit · right: kleiner Fix

## Progress Log

- 2026-12-24 09:30 · created as Draft
- 2026-12-24 13:07 · Draft → Ready · refined: bug batch
- 2026-12-24 16:34 · base 97b9d50
- 2026-12-24 16:34 · Ready → In Progress · delivery started, lean mode
- 2026-12-24 16:36 · In Progress → In QA · dev done, 1163 green
- 2026-12-24 16:37 · In QA → In Acceptance · QA pass: 1163 tests
- 2026-12-24 16:37 · In Acceptance → Done
