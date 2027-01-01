---
title: "Großes Bergungsschiff und Pendelbergung"
date: 2027-01-01
description: "Ein zweites, größeres Bergungsschiff und ein Pendelauftrag, der ein Feld von selbst leer räumt."
---

# 397 — Großes Bergungsschiff und Pendelbergung

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: Ship
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Ein zweites, größeres Bergungsschiff und ein Pendelauftrag, der ein Feld von selbst leer räumt.

## Context

Es gibt ein Bergungsschiff mit 500 m³; ein starkes Nest braucht grob über 20 Fahrten von Hand. Siehe [Ships](../../development/reference/ships.md).

## Decisions

### Beides (2027-01-01, User)

Eine zweite Schiffsgröße und automatisches Pendeln. Verworfen: Forschung für mehr Laderaum.

### Einzelregeln (2027-01-01, PO)

- Großes Bergungsschiff: 2000 m³, dreifache Baukosten und Bauzeit, braucht eine neue Forschung nach dem Schiffbau.
- Pendeln gilt für beide Größen. Man wählt Feld und eigenen Zielplaneten; das Schiff birgt alle Stoffe, fliegt voll
  oder bei leerem Feld hin, entlädt und kehrt zurück, bis das Feld leer ist.
- Fehlt Vorrat, Reichweite oder Platz im Lager, wartet es und nennt den Grund. Abbrechen geht jederzeit.
- Läuft im Welt-Tick weiter, ein langer Zeitsprung ergibt dasselbe wie viele kurze.

### Dev-Modell

opus: selbstlaufende Flüge mit Versorgung und Zuständen, Muster wie Handelsrouten.

## Open Questions

Keine

## Acceptance Criteria

- [x] Das große Bergungsschiff lädt 2000 m³, kostet das Dreifache und ist erst mit seiner Forschung baubar (Test)
- [x] Ein Pendelauftrag räumt ein Feld, das mehrere Fahrten braucht, vollständig auf den Zielplaneten (Test)
- [x] Ohne Vorrat oder Lagerplatz wartet das Schiff mit Grund und macht danach weiter, ohne Fracht zu verlieren (Test)
- [x] Abbrechen beendet das Pendeln, Schiff und Fracht bleiben erhalten (Test)
- [x] Ein langer Zeitsprung und viele kurze ergeben denselben Stand (Test)
- [x] Konsole und Web starten, zeigen und beenden das Pendeln (Test)
- [x] `ships.md` und die Wiki-Seite Bergungsschiff beschreiben es (Code-Durchsicht)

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

Feld mit mehr Inhalt als ein Laderaum; Zielplanet mit fast vollem Lager.

## Status

`Done`

## Learnings

- 2027-01-01 · dev · pitfall · new ShipType: DriveTest::tanks() must list it; new waiting state needs an exception in StrandedFleetService; new WorldTickService dependency breaks WorldTickServiceTest
- 2027-01-01 · dev · fit · right: many places, clear patterns

## Progress Log

- 2027-01-01 14:00 · created as Draft
- 2027-01-01 14:00 · Draft → Ready · user decided product questions 2027-01-01
- 2027-01-01 16:42 · base 2e6c528
- 2027-01-01 16:42 · Ready → In Progress · delivery started
- 2027-01-01 17:04 · dev done: 3252, 1 test table fixed after
- 2027-01-01 17:04 · In Progress → In QA
- 2027-01-01 17:08 · In QA → In Acceptance · QA pass: 344 affected, 3252 by dev
- 2027-01-01 17:08 · In Acceptance → Done · PO accepted
