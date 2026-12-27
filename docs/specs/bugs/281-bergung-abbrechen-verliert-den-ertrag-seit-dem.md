---
title: "Bergung abbrechen verliert den Ertrag seit dem letzten Tick"
date: 2026-12-24
description: "Seit den Welt-Ticks wird Bergung nur je Tick gutgeschrieben; ein Abbruch verliert bis zu 15 Minuten."
---

# 281 — Bergung abbrechen verliert den Ertrag seit dem letzten Tick

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary


## Repro Steps

Siehe Summary und Akzeptanzkriterien.

## Expected vs Actual

Siehe Akzeptanzkriterien.

## Root Cause

Seit den Welt-Ticks schreibt `SalvageProcessor` nur je Tick gut; `StopSalvageCommandService` verwirft die Zeit seit dem letzten Tick.

## Decisions

### Beim Stoppen abrechnen (PO, 2026-12-27)

Das Stoppen rechnet bis zur Spielzeit ab, mit denselben Grenzen wie der Tick (Feld, Frachtraum, Tank). Verworfen: Ertrag je Sekunde laufend buchen.

### Dev-Modell (2026-12-27)

sonnet

## Open Questions

None

## Acceptance Criteria

- [x] Zuerst ein Test, der ohne die Änderung fehlschlägt.
- [x] Stoppen 10 Minuten nach dem letzten Tick bringt den Ertrag dieser 10 Minuten und verbraucht den passenden Vorrat (Test).
- [x] Mehrfaches Starten und Stoppen in kurzer Folge bringt nie mehr als durchgehendes Bergen und verbraucht nie weniger Vorrat (Test).
- [x] Volle Suite grün; Referenzseite und Wiki beschreiben den Stand.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| anderer Ertrag je Minute | Balancing |

## Affected Tests

| Test | What is added |
|------|---------------|
| PHPUnit je AC | siehe ACs |

## Fixtures Needed

None

## Status

`Done`

## Learnings

- 2026-12-27 · dev · pitfall · Buchungen ausserhalb des Ticks brauchen WorldTickStore::lock() plus refresh, und ueberfaellige Ticks einzeln nachspielen (SalvageProcessor::settle).
- 2026-12-27 · dev · gap · Abflug (FleetRouteService) und erneuter StartSalvage verlieren den Ertrag ebenfalls; eigenes Ticket.
- 2026-12-27 · dev · fit · right: Ticks und Sperre
- 2026-12-27 · tester · pitfall · Andere Servicedatei in den Testcontainer mounten hinterlaesst veralteten var/cache/test: zwischen den Laeufen loeschen.
- 2026-12-27 · tester · fit · right: Tick-Replay und Tankreserve
- 2026-12-27 · qa · gap · Sperre/refresh-Pfad hat keinen Test: parallelen Tick per DBAL-Schreiben an ships am EntityManager vorbei simulieren (AC in 342).
- 2026-12-27 · qa · fit · right: Doppelbuchung geprueft

## Progress Log

- 2026-12-24 17:10 · created as Draft
- 2026-12-27 14:21 · Draft → Ready · PO 2026-12-27: mit User besprochen
- 2026-12-27 16:55 · base a6dcc61, branch wip/281
- 2026-12-27 16:55 · Ready → In Progress · delivery started
- 2026-12-27 17:01 · In Progress → In QA
- 2026-12-27 17:04 · In QA → In Acceptance · QA pass: 1980 PHP, 42 JS
- 2026-12-27 17:04 · In Acceptance → Done
