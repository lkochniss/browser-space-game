---
title: "Fracht ins All abwerfen"
date: 2026-12-27
description: "Der Spieler wirft Fracht eines eigenen Schiffs ab; sie ist verloren und der Laderaum wird frei."
---

# 350 — Fracht ins All abwerfen

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: Ship
- **Blocked By**: 341
- **Dev Model**: sonnet

## Summary

Der Spieler wirft Fracht eines eigenen Schiffs ins All ab. Sie ist verloren, der Laderaum wird frei. Damit löst er auch eine Route, deren Laderaum durch nicht entladbare Fracht blockiert ist.

## Context

Seit 341 wartet eine Route, wenn Fracht an Bord nirgends entladen werden kann ([Handel](../../development/reference/trade.md)).

## Decisions

### 2026-12-27 · Abwerfen, endgültig verloren
Manuelle Aktion, Fracht geht ins All und macht Platz (User).

### 2026-12-27 · Umfang
(PO) Je Rohstoff, Menge wählbar, Vorgabe alles. Jederzeit, auch im Flug. Mit Rückfrage, weil unumkehrbar. Nur Fracht, nicht der Flugvorrat. Keine Trümmer im All. Im Web (Schiffsseite und Link am Wartegrund der Route) und in der Konsole über dieselbe Aktion.

### Dev-Modell
sonnet: eine Aktion, zwei Oberflächen.

## Open Questions

None

## Acceptance Criteria

- [x] Abwerfen verringert die Fracht um die gewählte Menge; nichts landet auf einem Planeten oder im All (Test).
- [x] Fremde Schiffe, mehr als an Bord und Mengen <= 0 werden mit deutschem Grund abgelehnt; ohne gültiges Formular-Token passiert nichts (Test).
- [x] Vor dem Abwerfen fragt Web und Konsole nach (Test).
- [x] Eine blockierte Route fährt im nächsten Tick weiter, nachdem die Fracht abgeworfen ist (Test).
- [x] Die Seite ist bei 360 px ohne seitliches Rollen bedienbar.
- [x] Volle Suite grün; Referenz und Spielerwiki beschreiben den Stand.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Lagerbestände auf Planeten vernichten | nicht gewünscht |
| Automatisches Abwerfen durch Routen oder Gouverneur | nur manuell |

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

Schiff mit Fracht; blockierte Route aus `TradeRouteFillTest`.

## Status

`Done`

## Learnings

- 2026-12-27 · dev · pitfall · Flugverbrauch wird erst bei Ankunft aus der Transportfracht gebucht (FleetSupplies): jede neue Art, Fracht zu entfernen, muss fliegende Flotten beachten.
- 2026-12-27 · dev · fit · hard: Flugvorrat, Rueckweg, Bergung
- 2026-12-27 · qa · aha · 360-px-Pruefung: Wrapper-HTML mit flex:none-iframes in public/ einer Scratch-Kopie, scrollWidth ausgeben; Kopie hat eigene demo.db.
- 2026-12-27 · qa · fit · hard: Flugvorrat ueber viele Zustaende

## Progress Log

- 2026-12-27 20:43 · created as Draft
- 2026-12-27 20:43 · Draft → Blocked
- 2026-12-27 21:02 · Aus 341-QA (should-fix): catch DomainException in TradeRouteProcessor::waitingCause() ohne Test (fortgesetzte Route, Ziel unerreichbar, waiting() = null ohne Wurf, naechster Tick pausiert); dort mit erledigen.
- 2026-12-27 21:02 · Blocked → Ready · 341 done
- 2026-12-27 21:02 · base de139f5, branch wip/350
- 2026-12-27 21:02 · Ready → In Progress · delivery started
- 2026-12-27 21:14 · PO: Schutz der Fracht, die als Flugvorrat der laufenden Etappe (und des Rueckwegs) dient, akzeptiert; 'jederzeit' gilt fuer alles andere.
- 2026-12-27 21:14 · In Progress → In QA
- 2026-12-27 21:20 · In QA → In Acceptance · QA pass: 2280 PHP, 42 JS, 360 px geprueft
- 2026-12-27 21:20 · In Acceptance → Done
