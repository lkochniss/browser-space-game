---
title: "Routenvorschläge zur Wahl"
date: 2026-12-25
description: "Die Flugvorschau zeigt mehrere Routen; der Spieler wählt eine."
---

# 332 — Routenvorschläge zur Wahl

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: fleet
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Die Flugvorschau zeigt bis zu drei Routen mit Dauer und Tankstellen, der Spieler wählt eine.

## Context

Heute gilt immer die schnellste Route ([Zwischenstopps](../../development/reference/fleets.md#zwischenstopps-t-307)).

## Decisions

### Vorschläge zur Wahl (2026-12-25, User)

Wie bei einem Navi: schnellste, größter Überschuss, wenigste Stopps. Verworfen: Filter, Stopps selbst setzen.

### Regeln (2026-12-25, PO)

"Größter Überschuss" ist die Route, deren knappster Stopp nach dem Tanken den größten Vorrat behält; bei Gleichstand
die schnellere. Gleiche Routen erscheinen einmal mit allen Namen. Vorauswahl ist die schnellste. Die gewählten Stopps
werden gespeichert und eingehalten; ist einer nicht mehr möglich, sucht das Spiel wie bisher neu und sagt das.
Kolonieschiffe bekommen nur versorgte Routen. Je Stopp stehen Name, Planetentyp und getankte Menge dabei.

### Dev-Modell (2026-12-25)

opus: Routensuche mit Tankstand, Speichern der Wahl, Weiterflug.

## Open Questions

Keine

## Acceptance Criteria

- [ ] Mit zwei möglichen Stopps (einer näher, einer mit mehr Vorrat) zeigt die Vorschau beide Routen mit Dauer und Tankmengen, in Web und Konsole (Test).
- [ ] Die gewählte Route wird geflogen, auch nach dem Neuberechnen am Stopp (Test).
- [ ] Ohne Auswahl verhält sich der Start wie heute (bestehende Tests).
- [ ] Wird ein gewählter Stopp unmöglich, fliegt die Flotte eine andere Route und die Anzeige nennt das (Test).
- [ ] Kolonieschiffe bekommen nur Routen, deren Stopps genug haben (Test).
- [ ] Bei 360 px ist die Wahl ohne seitliches Rollen bedienbar.
- [ ] `fleets.md` und Wiki beschreiben die Wahl.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Filter nach Planetentyp, Stopps selbst setzen | verworfen |

## Affected Tests

| Test | What is added |
|------|---------------|
| Flotten-, Kolonie- und Web-Tests | ACs oben |

## Fixtures Needed

Zwei Stopp-Kandidaten mit unterschiedlicher Dauer und Vorrat

## Status

`In Progress`

## Progress Log

- 2026-12-25 11:57 · created as Draft
- 2026-12-25 11:57 · Draft → Ready · mit User besprochen
- 2026-12-27 14:08 · base d33bcca, branch wip/332
- 2026-12-27 14:08 · Ready → In Progress · delivery started
