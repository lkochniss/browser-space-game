---
title: "Start-Eisenmine auf Stufe 5"
date: 2026-12-24
description: "Die ersten Bauschritte dauern Minuten statt Stunden."
---

# 266 — Start-Eisenmine auf Stufe 5

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Die ersten Bauschritte dauern Stunden. Eine schnellere Start-Mine bringt sie auf Minuten.

## Context

Aus den Demo-Läufen vom 2026-12-24 (13 Läufe, bis 2000 Ticks; ein Tick = 15 Minuten). Am Anfang wartet man vor jedem Bauschritt 10 Ticks (2,5 Stunden) auf Eisen.

## Decisions

### 2026-12-24 · Schnellere Start-Mine

Die Eisenmine am Start wird schneller, damit die ersten Schritte Minuten statt Stunden dauern. (User)

### 2026-12-24 · Stufe 5

Die Start-Mine ist eine fertige Mine auf Stufe 5 (50 Eisen je Tick): 100 Eisen in 30 Minuten. Das Eisen-Vorkommen hält damit nach dem Maßstab aus 255 noch 2 Jahre. Kürzer als ein Tick (15 Minuten) geht nicht. Verworfen: höhere Basisförderung (würde alle Minen und Vorkommen verschieben). (PO)

## Open Questions

None

## Acceptance Criteria

- [x] Der Startplanet hat eine fertige Eisenmine auf Stufe 5 (Test)
- [x] Vom echten Start stehen die drei Versorger und das Forschungslabor nach höchstens 8 Ticks (Test, schlägt ohne Fix fehl)
- [x] Bestehende Spielstände bleiben unverändert (Test)
- [x] Wiki-Notiz unter `docs/wiki/` und technische Referenzseite beschreiben die neuen Werte

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

Frischer Claim ohne Demo-Buff.

## Status

`Done`

## Learnings

- 2026-12-24 · dev · pitfall · Höhere Start-Stufe erhöht auch Lagerkapazität und Stromverbrauch; rund ein Dutzend Tests haben die Werte fest.
- 2026-12-24 · dev · fit · right: eine Zeile plus Folgen
- 2026-12-24 · tester · fit · right: drei Tests
- 2026-12-24 · qa · fit · right: eine Zeile

## Progress Log

- 2026-12-24 13:31 · created as Draft
- 2026-12-24 13:31 · Draft → Ready · user: all three from demo runs
- 2026-12-24 14:30 · base 706ad11
- 2026-12-24 14:30 · Ready → In Progress · delivery started
- 2026-12-24 14:33 · dev done: START_IRON_MINE_LEVEL 5, lab ready at tick 7
- 2026-12-24 14:35 · In Progress → In QA
- 2026-12-24 14:36 · In QA → In Acceptance · QA pass: 1104 tests
- 2026-12-24 14:36 · In Acceptance → Done
