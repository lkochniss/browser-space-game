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

Binden die nicht abreissbaren Gebaeude alle Arbeiter, geht nichts mehr. Bau und Ausbau halten deshalb Arbeiter fuer den naechsten Siedlungsausbau frei.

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

## Open Questions

None

## Acceptance Criteria

- [ ] Bau und Ausbau (ausser Siedlung) werden abgelehnt, wenn danach weniger Arbeiter frei sind als der guenstigste Siedlungsausbau braucht; deutsche Meldung mit Grund, keine Zustandsaenderung.
- [ ] Siedlung bauen und ausbauen ist von der Reserve nicht betroffen.
- [ ] Ohne moeglichen Siedlungsausbau gilt keine Reserve.
- [ ] Web und Konsole zeigen denselben Sperrgrund vor dem Klick.
- [ ] Die verhungerte Kolonie kann ihre Versorger weiter bauen.
- [ ] Die Werte der Spiellaeufe A bis C werden nicht schlechter.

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
| `tests/Building/` | Ablehnung, Ausnahmen, kein Zustand geaendert |

## Fixtures Needed

Planet mit genau so vielen freien Arbeitern, dass der Bau passt, die Reserve aber nicht mehr.

## Status

`In Progress`

## Learnings

- 2026-12-31 · dev · escalation · Reserve rule derived from HUB populationCost, which is 0 since T-285: the rule is a silent no-op and the dead end is practically unreachable.
- 2026-12-31 · po · gap · Refined on the old root cause without checking the code/config value; before asking the user, verify the premise (cost values) in the config.
- 2026-12-31 · dev · fit · hard: ticket premise no longer holds

## Progress Log

- 2026-12-24 14:15 · created as Draft
- 2026-12-31 15:51 · Draft → Ready · mit dem User verfeinert
- 2026-12-31 17:35 · base 8f9bb7e
- 2026-12-31 17:35 · Ready → In Progress · delivery started
- 2026-12-31 17:36 · In Progress → Pending · Siedlung braucht 0 Arbeiter (T-285): Regel waere wirkungslos. Vorschlag: schliessen mit Regressionstest
- 2026-12-31 18:01 · User 2026-12-31: schliessen mit Regressionstest (Siedlung bei 0 freien Arbeitern, HUB kostet 0 auf jeder Stufe); Test nach 379
- 2026-12-31 18:04 · Pending → Ready · User: schliessen mit Test
- 2026-12-31 18:04 · Ready → In Progress
