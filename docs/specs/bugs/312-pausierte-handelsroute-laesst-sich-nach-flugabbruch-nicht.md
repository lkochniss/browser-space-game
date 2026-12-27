---
title: "Pausierte Handelsroute laesst sich nach Flugabbruch nicht fortsetzen"
date: 2026-12-25
description: "Nach Abbruch oder Rueckzug ihrer Flotte pausiert die Route nach dem Fortsetzen sofort wieder, bis die Flotte von Hand zum Ziel der Etappe geflogen wird (QA 307)."
---

# 312 — Pausierte Handelsroute laesst sich nach Flugabbruch nicht fortsetzen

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

Nach Abbruch oder Rückzug bleibt die Flotte liegen; `TradeRouteProcessor::endedElsewhere` pausiert die Route nach dem Fortsetzen sofort wieder (`trade.md`).

## Decisions

### Fortsetzen fliegt weiter (PO, 2026-12-27)

Beim Fortsetzen schickt die Route die Flotte zum Ziel der laufenden Etappe. Geht das nicht (Weite, Vorrat), bleibt sie pausiert oder wartet und nennt den Grund.

### Dev-Modell (2026-12-27)

sonnet

## Open Questions

None

## Acceptance Criteria

- [x] Zuerst ein Test, der ohne die Änderung fehlschlägt.
- [x] Nach Flugabbruch und Fortsetzen fliegt die Flotte zum Ziel der Etappe, die Fracht bleibt erhalten (Test).
- [x] Reicht der Vorrat nicht, wartet die Route ohne Verlust und ohne erneutes Pausieren (Test).
- [x] Liegt das Ziel außer Reichweite, wird das Fortsetzen mit deutschem Grund abgelehnt (Test).
- [x] Volle Suite grün; Referenzseite und Wiki beschreiben den Stand.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Ausweichziele | die Route hat genau zwei Planeten |

## Affected Tests

| Test | What is added |
|------|---------------|
| PHPUnit je AC | siehe ACs |

## Fixtures Needed

Pausierte Route, Flotte an einem dritten eigenen Planeten

## Status

`Done`

## Learnings

- 2026-12-27 · dev · pitfall · Nach Abbruch ist die Flotte beim Fortsetzen noch unterwegs: Absicht persistieren statt nur im Resume-Handler handeln.
- 2026-12-27 · dev · gap · Handelsrouten zeigt weder Web noch Konsole; kein Wiki Handel.md.
- 2026-12-27 · dev · fit · right: persistiertes Flag und Migration
- 2026-12-27 · tester · pitfall · Neue gemappte Spalte braucht Eintrag in DemoSession (nachruestbar + Upgrade), sonst OutdatedSaveException; NOT NULL mit Default eigene Liste.
- 2026-12-27 · tester · fit · right: fand Altstand-Fehler
- 2026-12-27 · doc · fit · easy: trade.md und Wiki
- 2026-12-27 · qa · pitfall · TradeRoute::resume() macht aus SINGLE_TRIP ACTIVE (240); Routen-UI (341) muss den Modus erhalten und waitingCause() anzeigen.
- 2026-12-27 · qa · fit · right: Flag und Altstand geprueft

## Progress Log

- 2026-12-25 05:16 · created as Draft
- 2026-12-27 14:21 · Draft → Ready · PO 2026-12-27: mit User besprochen
- 2026-12-27 16:16 · base 278f8f4, branch wip/312
- 2026-12-27 16:16 · Ready → In Progress · delivery started
- 2026-12-27 16:29 · In Progress → In QA
- 2026-12-27 16:33 · In QA → In Acceptance · QA pass: 1940 PHP, 42 JS
- 2026-12-27 16:33 · In Acceptance → Done
