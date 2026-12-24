---
title: "Neue Siedler auf dem Heimatplaneten"
date: 2026-12-24
description: "Fällt die Heimat auf 0 Einwohner, treffen nach einer Wartezeit neue Siedler ein."
---

# 260 — Neue Siedler auf dem Heimatplaneten

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Fällt ein Planet auf 0 Einwohner, ist er für immer tot. Die Heimat soll sich erholen.

## Context

Aus 219.

## Decisions

### 2026-12-24 · Siedler nur auf der Heimat

Auf der Heimat treffen nach einer Wartezeit neue Siedler ein, sobald Versorgung vorhanden ist. Kolonien müssen neu beliefert werden. Verworfen: Erholung überall; nur per Schiff. (User)

### 2026-12-24 · Werte

Wartezeit 96 Ticks mit Bevölkerung 0 und vorhandenem Wasser und Nahrung (Vorrat oder Produktion). Dann 50 Siedler, wie beim Start. Ohne diese Voraussetzung läuft die Wartezeit nicht; gibt es weder Vorrat noch Versorger, stellt die Ankunft einen Notvorrat für 96 Ticks mit, damit man nachbauen kann. (PO)

### 2026-12-24 · Je Gut getrennt

Wasser und Nahrung werden einzeln beurteilt: ein fehlendes Gut ohne Versorger bringt Notvorrat mit; die Wartezeit ruht nur, solange dafür ein Versorger im Bau ist. Verworfen: wörtliche Lesart (eine Heimat mit nur einem der beiden Güter bliebe für immer tot). (PO)

### 2026-12-24 · Heimat leergeräumt

Wer alle Bewohner wegbringt, bekommt ebenfalls nach 96 Ticks neue Siedler. Kein Schlupfloch: 50 je Tag liegt weit unter dem normalen Wachstum. (PO)

## Open Questions

None

## Acceptance Criteria

- [x] Heimat mit 0 Einwohnern und Versorgung: nach 96 Ticks leben dort 50 Siedler (Test, schlägt ohne Fix fehl)
- [x] Heimat ohne Vorrat und Versorger: nach 96 Ticks kommen Siedler mit Notvorrat, und die drei Versorger lassen sich bauen (Test)
- [x] Eine Kolonie mit 0 Einwohnern bekommt keine Siedler (Test)
- [x] Wiederholtes Aussterben erzeugt keinen Rohstoffgewinn über den Notvorrat hinaus, und der Notvorrat kommt nur bei leerem Lager (Test)
- [x] Wiki-Notiz unter `docs/wiki/` und technische Referenzseite beschreiben das Verhalten

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

Heimat und Kolonie mit 0 Einwohnern.

## Status

`Done`

## Learnings

- 2026-12-24 · dev · pitfall · Neue planets-Spalte: nullable, Migration, DemoSession::ADDED_PLANET_COLUMNS und der Alt-Spielstand-Test.
- 2026-12-24 · dev · fit · right: Widerspruch im Ticket
- 2026-12-24 · tester · fit · right: Kanten bei Bau und Förderung
- 2026-12-24 · qa · fit · right: Prozessor und Spalte

## Progress Log

- 2026-12-24 13:06 · created as Draft
- 2026-12-24 13:06 · Draft → Ready · refined with user: dead ends
- 2026-12-24 14:45 · base 7b3dfb4
- 2026-12-24 14:45 · Ready → In Progress · delivery started
- 2026-12-24 14:48 · dev done: processor 15, migration, per-good emergency supply
- 2026-12-24 14:51 · In Progress → In QA
- 2026-12-24 14:52 · In QA → In Acceptance · QA pass: 1139 tests
- 2026-12-24 14:52 · In Acceptance → Done
