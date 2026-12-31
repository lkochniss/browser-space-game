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

Unbekannt, Teil der Arbeit.

## Decisions

### Wo behoben wird (2026-12-31, PO)

Liegt die Ursache im Spiel, wird sie dort mit Regressionstest behoben; liegt sie im Skript, bricht das Skript nach einer
Obergrenze mit Ursache ab. Braucht der Fix eine Spielregel-Entscheidung, bleibt das Ticket offen.

### Dev-Modell

sonnet.

## Open Questions

None

## Acceptance Criteria

- [ ] Die Ursache steht im Ticket unter Root Cause, belegt an mindestens einer haengenden Galaxie.
- [ ] Die Galaxien 19, 36 und 37 enden in Szenario C (mit Ergebnis oder mit benanntem Abbruchgrund).
- [ ] Ein Spielfehler, falls gefunden, hat einen Test, der ohne den Fix fehlschlaegt.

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

`In Progress`

## Progress Log

- 2026-12-31 14:20 · created as Draft
- 2026-12-31 21:17 · Draft → Ready · gefuellt
- 2026-12-31 21:17 · base 2d1a7e3
- 2026-12-31 21:17 · Ready → In Progress · delivery started
