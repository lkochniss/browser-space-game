---
title: "Zwei Antriebe und Effizienzforschung"
date: 2026-12-24
description: "Jedes Schiff hat einen Systemantrieb und einen Sternenantrieb; Forschung macht beide schneller und etwas sparsamer. Heute hat Antriebsforschung außer dem Freischalten keine Wirkung."
---

# 295 — Zwei Antriebe und Effizienzforschung

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Jedes Schiff hat einen Systemantrieb und einen Sternenantrieb; Forschung macht beide schneller und etwas sparsamer. Heute hat Antriebsforschung außer dem Freischalten keine Wirkung.

## Context

Baut auf 287, 293 und 294 auf.

## Decisions

### 2026-12-24 · Zwei Antriebe

Einer für Reisen im System, einer für dazwischen; Forschung macht sie effizienter: etwas schneller, Verbrauch nur sehr wenig und erst spät spürbar. Sprungweiten 2, 4, 10. (User)

### 2026-12-24 · Startwerte

Stufen: Wasserstoff 1,0, Ionen 1,2, Fusion 1,4, Antimaterie 1,6; Hyperraum 1,0, Warp 1,3, Sprungantrieb 1,6. Bestehende Antriebsforschungen bleiben als Stufen, der je Schiff gespeicherte Antrieb wird nicht mehr ausgewertet. (PO)

## Open Questions

Keine

## Acceptance Criteria

- [x] Jedes Schiff nutzt im System den besten erforschten Systemantrieb und zwischen Systemen den besten erforschten Sternenantrieb, ohne Neubau (Test)
- [x] Sprungweite ab dem letzten eigenen Planeten: Hyperraum 2, Warp 4, Sprungantrieb 10 Schritte; weitere Ziele werden vor dem Start abgelehnt (Test)
- [x] Je Antriebsart eine Effizienzforschung mit 10 Stufen: Tempo +3 % je Stufe, Verbrauch minus 0,2 % mal Stufe zum Quadrat (Stufe 1: 0,2 %, 5: 5 %, 10: 20 %), aufgerundet auf ganze Einheiten je Flug (Test)
- [x] Flugzeit, Tankbedarf, Rückflugreserve und Konsolenvorschau verwenden dieselben Werte (Test)
- [x] Bestehende Spielstände und Schiffe bleiben nutzbar (Test)
- [x] Schiffe eines alten Spielstands an fremden oder freien Planeten, deren Tank für den längeren Heimweg nicht reicht, werden einmalig so aufgefüllt, dass sie heimkommen (Test)
- [x] Wiki-Notiz und technische Referenzseite beschreiben das Verhalten

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

None

## Status

`Done`

## Learnings

- 2026-12-24 · dev · pitfall · Alte Spielstände: SQLite kann keine Spalte mit Fremdschlüssel droppen; Testmuster rebuildFleetsAsBefore295() in DriveTest.

## Progress Log

- 2026-12-24 18:42 · created as Draft
- 2026-12-24 18:42 · Draft → Ready · user agreed 2026-12-24
- 2026-12-24 18:43 · base 76f6e70
- 2026-12-24 18:43 · Ready → In Progress · delivery started, lean mode
- 2026-12-24 18:53 · In Progress → In QA · dev done, 1276 green
- 2026-12-24 18:55 · In QA → In Acceptance
- 2026-12-24 18:55 · In Acceptance → Done
