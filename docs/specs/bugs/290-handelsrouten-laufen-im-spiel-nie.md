---
title: "Handelsrouten laufen im Spiel nie"
date: 2026-12-24
description: "TradeRouteProcessor wird weder vom Welt-Tick noch sonst aufgerufen; beim Anschließen zählt eine wartende Route außerdem bei jedem Lauf eine Fahrt."
---

# 290 — Handelsrouten laufen im Spiel nie

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: opus

## Summary


## Repro Steps

Siehe Summary und Akzeptanzkriterien.

## Expected vs Actual

Siehe Akzeptanzkriterien.

## Root Cause

`TradeRouteProcessor` wird nirgends aufgerufen. Bei vollem Ziel pendelt die Route weiter; eine wartende Route zählt jeden Lauf eine Fahrt (`trade.md`).

## Decisions

### Anschließen (User, 2026-12-27)

Routen laufen mit dem Welt-Tick; ist das Ziel voll, wartet die Route. Verworfen: später.

### Regeln (PO, 2026-12-27)

Gebaut nach T-240. Die Route rechnet je Tick, ein langer Zeitsprung ergibt dasselbe wie viele kurze.

### Dev-Modell (2026-12-27)

opus: Zustandsautomat im Welt-Tick

## Open Questions

None

## Acceptance Criteria

- [x] Zuerst ein Test, der ohne die Änderung fehlschlägt.
- [x] Eine angelegte Route fliegt, entlädt und kehrt allein durch Welt-Ticks um (Test).
- [x] Ein Sprung über N Ticks ergibt denselben Stand wie N einzelne (Test).
- [x] Bei vollem Ziel bleibt die Flotte mit Fracht liegen, lädt nicht nach und verbraucht keinen Flugvorrat (Test).
- [x] `tripCounter` zählt jede Fahrt genau einmal, auch beim Warten (Test).
- [x] Ein Ziel außerhalb der Sprungweite wird beim Anlegen abgelehnt; eine pausierte Route nennt den Grund (Test).
- [x] Entladen und Laden nur auf eigenen Planeten; kein Schiff bleibt ohne Flotte oder Heimweg zurück (Test).
- [x] Volle Suite grün; Referenzseite und Wiki beschreiben den Stand.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Routen in der Web-Oberfläche | eigenes Ticket |
| mehr als zwei Stationen | Konzept |

## Affected Tests

| Test | What is added |
|------|---------------|
| PHPUnit je AC | siehe ACs |

## Fixtures Needed

Zwei eigene Planeten, Ziellager fast voll

## Status

`Done`

## Learnings

- 2026-12-27 · dev · pitfall · Im Welt-Tick steht die Uhr beim Nachholen am Ende: jeder gerufene Service braucht $now, auch preview/tankDemand; EntityManager wird je Tick geleert.
- 2026-12-27 · dev · aha · Trait App\Tests\Tick\WorldSnapshots prueft 'ein langer Sprung = viele kurze' in jedem Test.
- 2026-12-27 · dev · fit · right: Zustandsmaschine und Tick-Zeit
- 2026-12-27 · tester · pitfall · Alles, was vor der TickEngine Bestand liest oder bewegt, weicht zwischen einem Sprung und vielen ab, wenn advanceTo Bauten zwischen Ticks bucht (T-313). Heimat foerdert Eisenerz: Fixtures ohne Heimatgebaeude.
- 2026-12-27 · tester · fit · right: Reihenfolge-Fehler gefunden
- 2026-12-27 · dev · pitfall · Was advanceTo() nach dem letzten Tick bucht, muss im Tick vor jedem bestandsnutzenden Schritt auch gebucht werden.
- 2026-12-27 · qa · pitfall · TradeRouteProcessor plant je Abflug 2-3 Mal und flusht: 20 Routen machen aus einem 7-Tage-Nachholen 75 s statt 2,5 s. findByShip() ueberspringt CANCELLED-Routen, deren bound_ship_id bleibt Pflicht.
- 2026-12-27 · qa · gap · Kein Zeitbudget fuer langes Nachholen festgelegt.
- 2026-12-27 · qa · fit · right: opus passend

## Progress Log

- 2026-12-24 18:21 · created as Draft

Aus QA 295: Beim Anschließen auch ablehnen, was weiter als die Sprungweite liegt (CreateTradeRouteCommandService), und den Pausengrund nennen.
- 2026-12-25 13:52 · Aus 333-QA: bei vollem Ziellager pendelt die Route weiter, lädt nach und verbraucht Vorräte; sie soll warten.
- 2026-12-27 14:21 · Draft → Ready · PO 2026-12-27: mit User besprochen
- 2026-12-27 14:21 · Reihenfolge: nach 240 liefern
- 2026-12-27 14:51 · Aus 331: auch die Einzelfahrt muss bei vollem Ziel warten statt mit Fracht an Bord zu enden
- 2026-12-27 18:11 · Aus 342: MoveFleetCommandService und TradeRouteProcessor nehmen clock->now() statt der Tick-Zeit; beim Anschliessen die Tick-Zeit durchreichen.
- 2026-12-27 19:23 · Aus 240: recordCompletedLeg laeuft an AT_TARGET je Tick erneut, solange die Route auf Rueckfracht oder Vorrat wartet (tripCounter waechst). Beim Anschliessen mit beheben; neue Wartezweige muessen vorher zurueckkehren.
- 2026-12-27 19:28 · base 1853011, branch wip/290
- 2026-12-27 19:28 · Ready → In Progress · delivery started
- 2026-12-27 19:50 · In Progress → In QA
- 2026-12-27 19:55 · In QA → In Acceptance · QA pass: 2096 PHP, 42 JS
- 2026-12-27 19:55 · In Acceptance → Done
