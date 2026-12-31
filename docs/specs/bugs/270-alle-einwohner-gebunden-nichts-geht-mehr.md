---
title: "Alle Einwohner gebunden: nichts geht mehr"
date: 2026-12-24
description: "Sind am Bevölkerungslimit alle Einwohner in Gebäuden gebunden, lässt sich nichts mehr bauen oder ausbauen und nichts gibt Arbeiter frei, bis Abreißen (261) existiert."
---

# 270 — Alle Einwohner gebunden: nichts geht mehr

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Die vermutete Sackgasse (alle Einwohner gebunden) ist seit T-285 praktisch unerreichbar: die Siedlung braucht keine Arbeiter. Ein
Regressionstest haelt das fest, keine Regelaenderung.

## Repro Steps

1. Alles ausser HQ, letzter Siedlung und letzter Eisenmine abreissen.
2. Die Eisenmine ausbauen, bis keine Arbeiter mehr frei sind.

## Expected vs Actual

Erwartet: es gibt immer einen Weg zu mehr Arbeitern. Tatsaechlich: nichts gibt Arbeiter frei.

## Root Cause

`BuildBuildingCommandService::checkPopulation()` und der Ausbau pruefen nur die aktuellen Kosten. `KEEP_ONE` und HQ lassen sich nicht abreissen.

## Decisions

### Reserve fuer die Siedlung (2026-12-31, User)

Bau und Ausbau anderer Gebaeude werden abgelehnt, wenn danach keine Arbeiter fuer den naechsten Siedlungsausbau frei
waeren (verworfen: Stufe herunterbauen, nichts tun).

### Was "naechster Siedlungsausbau" heisst (2026-12-31, PO)

Die guenstigste Moeglichkeit, mehr Wohnraum zu schaffen: eine vorhandene Siedlung ausbauen, sonst eine neue bauen. Ist keine
mehr moeglich (Stufen und Plaetze voll), gibt es keine Reserve.

### Dev-Modell

opus: Regel an mehreren Stellen (Bau, Ausbau, Vorschau, Gouverneur, Spielskripte), eine uebersehene Stelle ist eine neue Sackgasse.

### Dev-Hinweise

- Ausnahme `keepsAlive()` bei verhungerter Kolonie (T-345) bleibt.
- Web- und Konsolen-Optionen muessen denselben Sperrgrund zeigen; der Gouverneur darf nicht daran haengen bleiben.
- Danach `tests/Playthrough/run.php`: die Werte duerfen sich nicht verschlechtern.

### Nachentscheidung (2026-12-31, User)

Schliessen mit Regressionstest. Die Reserve-Regel oben ist verworfen: sie waere immer 0.

## Open Questions

None

## Acceptance Criteria

- [x] Sind alle Einwohner gebunden, lassen sich Siedlung bauen und ausbauen, und danach sind Arbeiter frei.
- [x] Die Siedlung braucht auf keiner Stufe Arbeiter.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Gebaeude herunterstufen | verworfen |
| Bestehende Spielstaende ohne freie Arbeiter | keine Reparatur noetig, vor der Veroeffentlichung |

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/Building/Service/SettlementWithoutFreeWorkersTest.php` | beide ACs |

## Fixtures Needed

Echter Spielstart, Bevoelkerung am Wohnraum-Limit und vollstaendig gebunden.

## Status

`Done`

## Learnings

- 2026-12-31 · dev · escalation · Reserve rule derived from HUB populationCost, which is 0 since T-285: the rule is a silent no-op and the dead end is practically unreachable.
- 2026-12-31 · po · gap · Refined on the old root cause without checking the code/config value; before asking the user, verify the premise (cost values) in the config.
- 2026-12-31 · dev · fit · hard: ticket premise no longer holds
- 2026-12-31 · tester · pitfall · FlightRouter orders stops by lowest tank stock: dry-stop fixtures need more stock on the dry planet; Terran planets consume no oxygen.
- 2026-12-31 · tester · fit · right: world geometry and discriminating fixtures
- 2026-12-31 · qa · fit · right: test only

## Progress Log

- 2026-12-24 14:15 · created as Draft
- 2026-12-31 15:51 · Draft → Ready · mit dem User verfeinert
- 2026-12-31 17:35 · base 8f9bb7e
- 2026-12-31 17:35 · Ready → In Progress · delivery started
- 2026-12-31 17:36 · In Progress → Pending · Siedlung braucht 0 Arbeiter (T-285): Regel waere wirkungslos. Vorschlag: schliessen mit Regressionstest
- 2026-12-31 18:01 · User 2026-12-31: schliessen mit Regressionstest (Siedlung bei 0 freien Arbeitern, HUB kostet 0 auf jeder Stufe); Test nach 379
- 2026-12-31 18:04 · Pending → Ready · User: schliessen mit Test
- 2026-12-31 18:04 · Ready → In Progress
- 2026-12-31 18:21 · tests: volle Suite 3023 gruen
- 2026-12-31 18:21 · In Progress → In QA
- 2026-12-31 18:30 · In QA → In Acceptance · QA pass, volle Suite 3023
- 2026-12-31 18:30 · In Acceptance → Done
