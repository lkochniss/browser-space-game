---
title: "Spiellauf-Skript in Szenario C wird in einzelnen Galaxien nie fertig"
date: 2026-12-31
description: "Galaxie 23 (Stand vor 369) und 19, 36, 37 (heute) liefen ueber 30 Minuten ohne Ende; Endlosschleife im Skript oder im Spiel."
---

# 381 — Spiellauf-Skript in Szenario C wird in einzelnen Galaxien nie fertig

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Einzelne Zufalls-Galaxien im Spiellauf-Skript (Szenario C) laufen ueber 30 Minuten ohne Ende. Unklar ist, ob das Skript haengt
oder ein Fehler im Spiel.

## Repro Steps

1. `tests/Playthrough/run.php` Szenario C mit mehreren Galaxien-Seeds laufen lassen (Galaxie 19, 36, 37).
2. Der Lauf endet nicht (Zeitlimit im Container setzen).

## Expected vs Actual

Erwartet: jeder Lauf endet. Tatsaechlich: einzelne Galaxien laufen endlos.

## Root Cause

Fehler im Skript, nicht im Spiel. Es war auch keine Endlosschleife, sondern ein Lauf, der ab einem bestimmten Tick rund
80-mal langsamer wurde.

Belegt an Galaxie 19 (ab Tick 565), 36 (ab Tick 616) und 37 (ab Tick 584): Eine Versorgungs-Ausbaustufe auf der Kolonie S3
kostet 2700 Eisenerz, das ganze Schüttgutlager dort fasst 2525. `ScriptPlayer::percentFor()` deckelt den Anteil bei 100,
also meldete `sharesFor()`, dass der Betrag passt, statt ein Depot zu verlangen. `splitBulk()` stellte darauf immer
wieder dieselben Anteile ein (`iron_ore=100`), das Spiel nimmt das folgenlos an und das Skript zählte es als Aktion.
Folge: 80 Aktionen je Blick, 5 Blicke je Tick, rund 4 s je Tick bis Tick 1000 (etwa 30 Minuten), und die Heimat kam in
diesen Ticks nicht mehr dran. Dass das Spiel dieselben Anteile erneut annimmt, verschafft dem Spieler nichts.

Fix: `sharesFor()` gibt für einen Betrag über der Lagerkapazität `null` zurück (dann baut das Skript ein Depot). Als
Obergrenze bricht `visit()` mit Tick und letzter Aktion ab, wenn ein Blick 80 Aktionen erreicht. Test:
`tests/Playthrough/ScriptPlayerBulkStoreTest.php`.

Danach enden C19, C36 und C37 in je rund 2 Minuten bei Tick 1000 (S3 erreicht, S4 nicht: Zwischenstopp S1 ohne
Sauerstoff). Die Berichte für A, B, C und T (Standardgalaxien) sind unverändert. Galaxie 23 (Stand vor 369) wurde nicht
nachgestellt.

## Decisions

### Wo behoben wird (2026-12-31, PO)

Liegt die Ursache im Spiel, wird sie dort mit Regressionstest behoben; liegt sie im Skript, bricht das Skript nach einer
Obergrenze mit Ursache ab. Braucht der Fix eine Spielregel-Entscheidung, bleibt das Ticket offen.

### Dev-Modell

sonnet.

## Open Questions

None

## Acceptance Criteria

- [x] Die Ursache steht im Ticket unter Root Cause, belegt an mindestens einer haengenden Galaxie.
- [x] Die Galaxien 19, 36 und 37 enden in Szenario C (mit Ergebnis oder mit benanntem Abbruchgrund).
- [x] Ein Spielfehler, falls gefunden, hat einen Test, der ohne den Fix fehlschlaegt.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Balancing der Laeufe | eigenes Thema |

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/` | Regressionstest zur Ursache |

## Fixtures Needed

Die haengende Lage aus der Galaxie, moeglichst klein nachgebaut.

## Status

`Done`

## Learnings

- 2026-12-31 · dev · pitfall · ScriptPlayer::percentFor() caps at 100: check getStorageCapacityQuantity() before assuming shares fit.
- 2026-12-31 · dev · aha · Diagnose a slow playthrough by timing each visit() and dumping the last Journal events.
- 2026-12-31 · dev · fit · right: one cause in the test script

## Progress Log

- 2026-12-31 14:20 · created as Draft
- 2026-12-31 21:17 · Draft → Ready · gefuellt
- 2026-12-31 21:17 · base 2d1a7e3
- 2026-12-31 21:17 · Ready → In Progress · delivery started
- 2026-12-31 21:50 · In Progress → In QA · Skriptfehler, Tests vom Dev, Suite 3096 gruen; Pruefung durch PO (kein Produktcode)
- 2026-12-31 21:50 · In QA → In Acceptance · Review durch PO, Suite 3096
- 2026-12-31 21:50 · In Acceptance → Done
