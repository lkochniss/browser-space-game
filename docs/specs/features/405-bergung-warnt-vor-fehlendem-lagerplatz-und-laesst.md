---
title: "Bergung warnt vor fehlendem Lagerplatz und lässt sich begrenzen"
date: 2027-01-01
description: "Vor dem Start zeigt die Bergung, wie viel Lagerplatz sie höchstens belegt, und lässt sich auf Menge oder Dauer begrenzen."
---

# 405 — Bergung warnt vor fehlendem Lagerplatz und lässt sich begrenzen

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: Ship
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Vor dem Start zeigt die Bergung, wie viel Lagerplatz sie höchstens belegt und warnt, wenn er fehlt; sie lässt sich auf
Menge oder Dauer begrenzen, damit nichts verfällt.

## Context

Bergung und Entladen: [Resources](../../development/reference/resources.md), [Ships](../../development/reference/ships.md).
Baut auf 396 und 397 auf.

## Decisions

### Warnung und Grenze (2027-01-01, User)

Bei Bergungsschiffen eine Warnung, wenn kein Lagerplatz da ist, und die Angabe, wie viel höchstens belegt wird. Reicht es
nicht, gibt man der Bergung ein Maximum an Zeit oder Trümmern mit, damit nichts verschwendet wird.

### Einzelregeln (2027-01-01, PO)

- Gerechnet wird für den Planeten, an dem das Schiff entladen wird (Heimatplanet), je Stoff mit seinem Lageranteil.
- Höchstbelegung: Feldinhalt, begrenzt durch den freien Laderaum und die gewählte Grenze, in m³.
- Die Warnung blockiert nicht, man darf trotzdem starten.
- Grenze wahlweise als Menge (Einheiten) oder Dauer (Stunden Spielzeit); ohne Angabe wie bisher. Bei Erreichen hört die
  Bergung auf, der Rest bleibt im Feld.
- Vorschlag im Eingabefeld: so viel, wie derzeit ins Lager passt.

### Dev-Modell

sonnet: eine Aktion, zwei Oberflächen.

## Open Questions

Keine

## Acceptance Criteria

- [ ] Vor dem Start zeigen Konsole und Web die Höchstbelegung in m³ und den freien Platz am Entladeplaneten (Test)
- [ ] Passt ein Stoff nicht vollständig, steht eine Warnung mit Stoff und fehlender Menge da; starten geht trotzdem (Test)
- [ ] Mit Mengengrenze hört die Bergung bei genau dieser Menge auf, der Rest bleibt im Feld (Test)
- [ ] Mit Zeitgrenze hört sie nach dieser Dauer auf, auch bei einem langen Zeitsprung (Test)
- [ ] Alte Spielstände mit laufender Bergung laden und verhalten sich wie bisher (Test)
- [ ] `ships.md` und die Wiki beschreiben Warnung und Grenze (Code-Durchsicht)

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/Ship`, `tests/Controller`, `tests/Demo/Command` | Kriterien oben |

## Fixtures Needed

Trümmerfeld mit mehr Inhalt als freiem Lagerplatz; Bergungsschiff am Feld.

## Status

`In Progress`

## Progress Log

- 2027-01-01 16:52 · created as Draft
- 2027-01-01 16:52 · Draft → Ready · user request 2027-01-01, deliver after 397
- 2027-01-02 10:28 · base 5263f60
- 2027-01-02 10:28 · Ready → In Progress · delivery started
