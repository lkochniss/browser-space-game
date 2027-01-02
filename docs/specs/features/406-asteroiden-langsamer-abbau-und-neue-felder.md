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

### Respawn-Zeit und Inhalt (2027-01-01, User)

Ein leeres Feld erscheint erst nach 14 bis 28 Tagen neu. Ein Feld darf Rohstoffe für wenige Tage bis zu 70 Tagen haben,
damit Transport und Expansion wichtig sind. PO: je Erz 20.000 (knapp 3 Tage) bis 500.000 (69 Tage) bei 5 je Minute.

### Einzelregeln (2027-01-01, PO)

- Ein leeres Feld erscheint nach 14 bis 28 Tagen Spielzeit in einem anderen System desselben Clusters mit weniger als zwei
  Feldern, mit neuem Zufallsinhalt mit 1 bis 3 Erzen zu je 20.000 bis 500.000. Gibt es keines, im selben System.
- Anzeigen, Schätzungen und Bergungsgrenze (405) rechnen mit dem Tempo des Felds.
- Laufende Bergungen alter Spielstände rechnen ab dem Laden mit dem neuen Tempo.

### Dev-Modell

sonnet: Tempo je Feldart und ein zeitgesteuertes Neuentstehen.

## Open Questions

Keine

## Acceptance Criteria

- [x] An Asteroiden holt ein Bergungsschiff 5 je Minute, an Trümmerfeldern weiter 50 (Test)
- [x] Ein leer abgebautes Feld erscheint nach 14 bis 28 Tagen neu, nach der Regel unter "Einzelregeln" (Test)
- [x] Ein langer Zeitsprung und viele kurze ergeben denselben Stand (Test)
- [x] Neue Felder enthalten 20.000 bis 500.000 je Erz (Test)
- [x] Alte Spielstände laden (Test)
- [x] `poi.md`, `ships.md` und die Wiki nennen Tempo und Neuentstehen (Code-Durchsicht)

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

`Done`

## Learnings

- 2027-01-02 · dev · pitfall · many salvage tests in Ship, Demo and Trade had 50/min built into their numbers; a rate change is mostly test work
- 2027-01-02 · dev · pitfall · SalvageProcessor books nothing and drains no tank until a whole unit is reached (12 s on asteroids); very short time steps in tests change
- 2027-01-02 · dev · aha · a new table for old demo saves: follow addMissingStargates() plus an optional[] entry in DemoSession::assertSchemaIsCurrent()
- 2027-01-02 · dev · gap · 'same cluster' is undefined for start systems once there are several players (only gateSystem)
- 2027-01-02 · dev · fit · right: one rate move and one timed respawn; most effort in existing tests
- 2027-01-02 · doc · pitfall · after changing a rate, grep docs and wiki for the old value (50/min, x 50) and the removed method name
- 2027-01-02 · doc · pitfall · persistence.md's migration list had missed the previous ticket: compare the latest migration files with the list
- 2027-01-02 · doc · fit · right: 8 files plus one new reference section
- 2027-01-02 · tester · aha · random world events: set a min/max stub Randomizer in the container before first use plus fixed SolarSystemIds makes target choice testable
- 2027-01-02 · tester · gap · 'fewer than two fields' does not say whether debris fields count; code counts only asteroid fields
- 2027-01-02 · tester · fit · right: edge cases follow from ticket rules
- 2027-01-02 · qa · gap · ranges for respawned fields (20k-500k) and start fields (200k-500k) were blurred in wiki and poi.md; say which field a number means
- 2027-01-02 · qa · fit · right: one rate change and one timed respawn

## Progress Log

- 2027-01-01 16:58 · created as Draft
- 2027-01-01 16:58 · Draft → Ready · user decided 2027-01-01
- 2027-01-02 11:17 · base fe833b1
- 2027-01-02 11:17 · Ready → In Progress · delivery started
- 2027-01-02 11:37 · dev done: rate per field (asteroid 5, debris 50), field_respawns table and tick, old demo saves upgraded
- 2027-01-02 11:41 · tests: 20 new FieldRespawn tests, AC1-5; 679 targeted green
- 2027-01-02 11:41 · In Progress → In QA
- 2027-01-02 11:54 · QA pass: 3315/3315, js 47/47; PO: ACs met, wiki wording fixed
- 2027-01-02 11:54 · In QA → In Acceptance · QA pass
- 2027-01-02 11:54 · In Acceptance → Done
