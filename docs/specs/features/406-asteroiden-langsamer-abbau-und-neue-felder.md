---
title: "Asteroiden: langsamer Abbau und neue Felder"
date: 2027-01-01
description: "Asteroiden werden mit 5 je Minute abgebaut; ein leeres Feld erscheint nach Tagen an anderer Stelle neu."
---

# 406 — Asteroiden: langsamer Abbau und neue Felder

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: POI
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Asteroiden werden mit 5 je Minute abgebaut; ein leeres Feld erscheint nach Tagen an anderer Stelle neu.

## Context

[POI](../../development/reference/poi.md): 0 bis 2 Felder je System, 200.000 bis 500.000 je Erz, kein Nachwachsen. Heute
50 je Minute = 750 je Tick, eine Eisenmine liefert 15 je Stufe und Tick.

## Decisions

### Tempo und Neuentstehen (2027-01-01, User)

Viel langsamer, sonst gibt es nie Engpässe: 5 je Minute. Nur Asteroiden, Trümmerfelder bleiben bei 50 (wenig Inhalt).
Neue Felder sollen entstehen. Verworfen: 2 und 10 je Minute, ein Tempo für alles.

### Laufzeit eines Felds (2027-01-01, User)

Ein Erz soll 14 bis 28 Tage reichen, damit Rohstofftransport und Expansion wichtig sind. PO: Tempo bleibt 5 je Minute,
neue Felder enthalten 100.000 bis 200.000 je Erz (vorher 200.000 bis 500.000). Vorhandene Felder behalten ihren Inhalt.

### Einzelregeln (2027-01-01, PO)

- Ein leeres Feld erscheint nach 3 bis 5 Tagen Spielzeit in einem anderen System desselben Clusters mit weniger als zwei
  Feldern, mit neuem Zufallsinhalt mit 1 bis 3 Erzen zu je 100.000 bis 200.000. Gibt es keines, im selben System.
- Anzeigen, Schätzungen und Bergungsgrenze (405) rechnen mit dem Tempo des Felds.
- Laufende Bergungen alter Spielstände rechnen ab dem Laden mit dem neuen Tempo.

### Dev-Modell

sonnet: Tempo je Feldart und ein zeitgesteuertes Neuentstehen.

## Open Questions

Keine

## Acceptance Criteria

- [ ] An Asteroiden holt ein Bergungsschiff 5 je Minute, an Trümmerfeldern weiter 50 (Test)
- [ ] Ein leer abgebautes Feld erscheint nach 3 bis 5 Tagen neu, nach der Regel unter "Einzelregeln" (Test)
- [ ] Ein langer Zeitsprung und viele kurze ergeben denselben Stand (Test)
- [ ] Neue Felder enthalten 100.000 bis 200.000 je Erz, ein Erz reicht damit 14 bis 28 Tage (Test)
- [ ] Alte Spielstände laden (Test)
- [ ] `poi.md`, `ships.md` und die Wiki nennen Tempo und Neuentstehen (Code-Durchsicht)

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/Ship`, `tests/POI`, `tests/Tick` | Kriterien oben |

## Fixtures Needed

System mit fast leerem Feld, Nachbarsystem mit Platz; feste Zufallsquelle.

## Status

`Ready`

## Progress Log

- 2027-01-01 16:58 · created as Draft
- 2027-01-01 16:58 · Draft → Ready · user decided 2027-01-01
