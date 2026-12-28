---
title: "Eine Startregel für alle Routen"
date: 2026-12-28
description: "Eine Route fliegt ab 10 % Ladung, spätestens einmal am Tag mit dem, was da ist."
---

# 353 — Eine Startregel für alle Routen

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: Trade
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Alle Handelsrouten folgen einer einzigen Startregel: abfliegen, sobald 10 % des Laderaums gefüllt werden können, spätestens aber einmal am Tag mit dem, was da ist. Das ersetzt die Kleinstflüge bei knappem Ziel und ist die Grundlage für 349.

## Repro Steps

1. Versorgungsroute zu einem Ziel mit knappem Sauerstoff.
2. Die Route startet mit jeder Ladung, bis 48 Flüge je Tag.

## Expected vs Actual

Erwartet: wenige, sinnvolle Flüge. Ist: Kleinstflüge, die den Überschuss als Treibstoff verbrennen.

## Root Cause

Die Dringlichkeitsregel (`RouteLoad::isUrgent`) umgeht jede Mindestladung.

## Decisions

### Eine Regel (2026-12-28, User)

Ab 10 % Laderaum, spätestens einmal am Tag mit allem, was da ist. Gelegentliche fast leere Flüge sind in Ordnung: Der Spieler bekommt das durch passende Gebäude selbst in den Griff. Verworfen: Sonderregeln je Fall.

### Auslegung (2026-12-28, PO)

Gilt für jede Route, auch die des Gouverneurs. Gefüllt wird, was Quelle und Ziel zulassen. "Einmal am Tag": 96 Ticks seit dem letzten Abflug und mindestens 1 Einheit ladbar. Spielerpause geht vor.

### Dev-Modell (2026-12-28, PO)

opus: Startregeln haben in 349 dreimal zu Verklemmungen geführt.

### Dev-Hinweise

- `RouteLoad`, Startgrenzen in den Routen- und Gouverneursdiensten. Ladevolumen ist bruchzahlig (Nahrung 1,2; Kohle 1,8): in Volumen mit Abrundung rechnen, "voller Laderaum" nie verlangen.

## Open Questions

None

## Acceptance Criteria


- [x] Eine Route fliegt ab, sobald die ladbare Menge 10 % des Laderaums erreicht.
- [x] Darunter fliegt sie höchstens einmal je 96 Ticks, dann mit allem Ladbaren; bei 0 gar nicht.
- [x] Das gilt auch bei knappem Ziel und für Gouverneursrouten.
- [x] Matrix Ware (auch Sauerstoff, Nahrung, Kohle, Barren) mal Frachtergröße mal Entfernung 1 bis 3 über 8 Spieltage: keine Route steht trotz ladbarer Ware länger als einen Tag.
- [x] Referenz und Wiki beschreiben die Regel.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Stranden am Ziel | 358 |

## Affected Tests

| Test | What is added |
|------|---------------|
| Routentests | Startregel und Matrix |

## Fixtures Needed

Quelle mit wenig Ware, knappes Ziel, drei Frachtergrößen.

## Status

`Done`

## Learnings

- 2026-12-28 · dev · pitfall · Langlaeufe: Schiffe tanken Wasser, Nahrung, Sauerstoff an der Quelle, alle drei auffuellen; Ziele ohne Raumhafen nehmen nur 5er-Lose.
- 2026-12-28 · dev · fit · right: Stillstandsfaelle und Matrix
- 2026-12-28 · qa · pitfall · Neue Routen fliegen sofort: Tests fuer 'wartet unter 10 %' brauchen ein frisches lastDepartureAt.
- 2026-12-28 · qa · fit · right: Startregel, Lose und Wartegruende

## Progress Log

- 2026-12-28 01:26 · created as Draft
- 2026-12-28 09:18 · Draft → Ready · Startregel mit User 2026-12-28
- 2026-12-28 10:44 · base cc15a32
- 2026-12-28 10:44 · Ready → In Progress · delivery started
- 2026-12-28 11:08 · dev done: 2570 Tests gruen. PO: Pause des Gouverneurs (348) bleibt als Ausnahme; neue Route fliegt sofort, sobald etwas ladbar ist
- 2026-12-28 11:08 · In Progress → In QA
- 2026-12-28 11:14 · In QA → In Acceptance · QA pass: 2570 PHP, 43 JS
- 2026-12-28 11:14 · In Acceptance → Done
