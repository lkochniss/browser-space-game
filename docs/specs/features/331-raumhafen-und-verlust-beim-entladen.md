---
title: "Raumhafen und Verlust beim Entladen"
date: 2026-12-25
description: "Ohne Raumhafen lassen sich nur Grundstoffe entladen, 20 % gehen beim Eintritt verloren."
---

# 331 — Raumhafen und Verlust beim Entladen

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: building
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Auf einem Planeten ohne Raumhafen lassen sich nur Grundstoffe entladen, und 20 % gehen beim Eintritt in die
Atmosphäre verloren. Die Heimat hat einen Raumhafen, Kolonien müssen einen bauen.

## Context

Heute entlädt man überall verlustfrei ([Schiffe](../../development/reference/ships.md)). Einen Raumhafen gibt es
noch nicht; Ticket 100 nennt `SPACEPORT` für Handelsgebäude.

## Decisions

### Grundstoffe mit 20 % Verlust (2026-12-25, User)

Ohne Raumhafen kommen Wasser, Nahrung, Sauerstoff, Erze, Kohle und Silizium zu 80 % an (abgerundet). Barren und
Bauteile bleiben an Bord. Verworfen: 40 % Verlust, nur Vorräte.

### Heimat hat einen (2026-12-25, User)

Die Regel gilt auf jedem Planeten; die Heimat zählt ohne Bauplatz und ohne Kosten als Raumhafen, auch in alten
Spielständen.

### Gebäude und Grenzen (2026-12-25, PO)

Raumhafen: 500 Eisenerz, 100 Kohle, 2 Bauplätze, 10 Einwohner, einmal je Planet, ohne Forschung. Die Regel gilt
für jedes Entladen von Fracht auf einen Planeten, auch in Handelsrouten. Nicht betroffen: Stationen,
Aussteigen von Bevölkerung, Gründungsvorräte, Rückgabe beim Flugabbruch, Laden. Die Werte sind ein erster
Vorschlag und dürfen nach Spielläufen geändert werden.

## Open Questions

Keine

## Acceptance Criteria

- [ ] Der Raumhafen lässt sich in Web und Konsole mit den genannten Werten bauen; die Heimat braucht keinen (Test).
- [ ] Entladen ohne Raumhafen: von 100 Wasser kommen 80 an, die Fracht sinkt um 100; die Meldung nennt den Verlust (Test).
- [ ] Barren und Bauteile lassen sich dort nicht entladen, die Ablehnung sagt warum und ändert nichts (Test).
- [ ] Mit fertigem Raumhafen und auf der Heimat kommt alles an (Test); ein Raumhafen im Bau zählt nicht.
- [ ] Handelsrouten folgen derselben Regel (Test).
- [ ] Vor dem Entladen zeigt die Oberfläche, wie viel ankommt (Test).
- [ ] Gründungsvorräte, Abbruch und Stationen bleiben unverändert (bestehende Tests).
- [ ] `ships.md`, `buildings.md` und Wiki beschreiben die Regel.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Handel und weitere Gebäude aus 100, Raumhafen-Stufen | nicht verlangt |

## Affected Tests

| Test | What is added |
|------|---------------|
| Fracht-, Handelsrouten-, Bau- und Web-Tests | ACs oben |

## Fixtures Needed

None

## Status

`In Progress`

## Progress Log

- 2026-12-25 11:55 · created as Draft
- 2026-12-25 11:55 · Draft → Ready · mit User besprochen
- 2026-12-27 14:37 · base fbd9e2c, branch wip/331
- 2026-12-27 14:37 · Ready → In Progress · delivery started
