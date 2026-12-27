---
title: "Handelsrouten im Web anlegen und verwalten"
date: 2026-12-27
description: "Weder Web noch Konsole zeigen Handelsrouten; ohne Oberfläche kann ein Spieler Kolonien mit knappen Versorgern (338) und Industriewelten (340) nicht beliefern."
---

# 341 — Handelsrouten im Web anlegen und verwalten

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: Trade
- **Blocked By**: 290
- **Dev Model**: opus

## Summary

Eine Seite "Handel" im Web: Routen zwischen eigenen Planeten anlegen, ihren Zustand sehen und steuern. Eine Route füllt das Ziel bis zu eingestellten Mengen auf, mit mehreren Waren je Richtung und einem Mindestbestand an der Quelle.

## Context

Keine Oberfläche ruft die Routen-Commands auf ([Handel](../../development/reference/trade.md)). Aus 312: `TradeRouteProcessor::waitingCause()` liefert den Wartegrund, die Oberfläche muss ihn zeigen. Aus 240: Einzelfahrt und Dauerroute unterscheiden.

## Decisions

### 2026-12-27 · Ziel auffüllen
Je Ware eine Zielmenge; geladen wird nur, was am Ziel fehlt, höchstens eine Schiffsladung (User). Verworfen: feste Menge; beides wählbar.

### 2026-12-27 · Mehrere Waren
Bis zu 3 Waren je Richtung (User). Verworfen: eine je Richtung.

### 2026-12-27 · Mindestbestand an der Quelle
Je Ware ein Bestand, der an der Quelle bleibt; Vorgabe bei Wasser, Nahrung, Sauerstoff der Bedarf von 96 Ticks, sonst 0 (User).

### 2026-12-27 · Eigene Seite
Menüpunkt "Handel" mit Liste, Zustand, Wartegrund, Anlegen, Pause, Fortsetzen, Beenden (User). Verworfen: auf der Schiffsseite.

### 2026-12-27 · Wann gefahren wird
(PO) Die Route startet, wenn die lieferbare Menge mindestens 10 % der Schiffsladung ist, oder wenn am Ziel ein Versorger unter dem Bedarf von 96 Ticks liegt und etwas lieferbar ist. Sonst wartet sie und nennt den Grund. Reicht die Ladung nicht für alle Waren, gehen Versorger vor, dann in Listenreihenfolge. Bestehende Routen mit fester Menge werden zu Routen mit dieser Menge als Zielmenge. Das Web legt nur Dauerrouten an.

### Dev-Modell
opus: Schemaänderung mit Altständen, neue Ladelogik, neue Seite.

### Dev-Hinweise
`TradeRouteProcessor::waitingCause()` anzeigen (312). Modus beim Fortsetzen erhalten (240). Raumhafen-Regeln (331) und Tankbedarf (287) gelten weiter. Neue Spalten brauchen einen Eintrag in `DemoSession`. Tabellen auf 360 px als Karten (323).

## Open Questions

None

## Acceptance Criteria

- [x] Die Seite "Handel" legt eine Route mit Quelle, Ziel, freiem Transportschiff und bis zu 3 Waren je Richtung samt Zielmenge und Mindestbestand an; ungültige Eingaben werden mit deutschem Grund abgelehnt (Test).
- [x] Eine Route lädt je Ware höchstens "Zielmenge minus Bestand am Ziel" und lässt an der Quelle den Mindestbestand liegen (Test).
- [x] Sie startet erst ab 10 % der Ladung oder bei knappem Versorger am Ziel; sonst wartet sie (Test beider Grenzen).
- [x] Die Liste zeigt je Route Zustand, Etappe und Wartegrund; Pause, Fortsetzen und Beenden wirken (Test).
- [x] Ein bestehender Spielstand mit fester Route lädt und fährt weiter (Test).
- [x] Die Seite ist bei 360 px ohne seitliches Rollen bedienbar (Screenshot bei der Abnahme).
- [x] Ein Spiellauf zeigt eine Kolonie, die allein über eine Route mit Wasser und Nahrung versorgt wird.
- [x] Volle Suite grün; Referenz und Spielerwiki beschreiben den Stand.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Handel zwischen Spielern | später |
| Automatisch angelegte Routen | 095 |

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

Zwei eigene Planeten mit Raumhafen, ein Transportschiff; ein Altstand mit fester Route.

## Status

`Done`

## Learnings

- 2026-12-27 · dev · pitfall · 422-Antworten ohne Countdown (sonst Doppel-Submit); wartende Routen nicht je Tick neu suchen (TradeRouteDepartures); Demo-Heimat hat anfangs kein Wasser/Nahrung.
- 2026-12-27 · dev · gap · Ticket schwieg zu Zielen unter 10 % Laderaum, fehlender Rueckfracht und Versorgern, die nicht alle passen.
- 2026-12-27 · dev · fit · hard: Flugplanung, Altstaende, Zeitbudget
- 2026-12-27 · qa · pitfall · TradeRouteLoadPlanner::hold() rechnet Restfracht als frei; load() klemmt still auf 0: immer 'Rest an Bord + Quelle voll' testen.
- 2026-12-27 · qa · fit · hard: Planer/Prozessor/Cache
- 2026-12-27 · dev · aha · Lademenge: planen, entladen, mit canUnload=false neu planen; freier Laderaum zieht ab, was wirklich nicht entladbar ist.
- 2026-12-27 · dev · fit · hard: Laden, Entladen, Lagergrenzen
- 2026-12-27 · qa · pitfall · waiting() leitet die Bedingungen von advance() nach: jede Abweichung (wholeLots) wird stilles 'Laeuft'. Praedikat teilen; ohne Raumhafen mit Lagerrest != Vielfaches von 4 testen.
- 2026-12-27 · dev · aha · Testbarer Vertrag: nennt die Seite keinen Wartegrund, muss der naechste Tick etwas tun (Matrix in TradeRouteFillTest).
- 2026-12-27 · po · aha · Anzeige und Zustandsmaschine nie getrennt Bedingungen herleiten lassen.
- 2026-12-27 · qa · aha · Seeded Fuzz-Test (Waren, Lager, Raumhaefen, Zustand je Tick vergleichen) prueft 'kein Grund = Fortschritt' breiter als eine feste Matrix; nur bei Bedarf laufen lassen.
- 2026-12-27 · qa · gap · Fuer das Zeitbudget 672 Ticks gibt es keinen wiederholbaren Benchmark im Repo.
- 2026-12-27 · qa · fit · hard: drei QA-Runden

## Progress Log

- 2026-12-27 16:20 · created as Draft
- 2026-12-27 18:16 · Draft → Blocked
- 2026-12-27 19:38 · Aus 290: Anlegen muss Schiff im Bau und Mengen <= 0 ablehnen; Route wartet ohne Grund, wenn die Flotte an der Quelle weggeschickt wurde (waitingCause). Aus 240: UnloadStorageCheck rundet bei Kleinstmengen.
- 2026-12-27 19:55 · Aus 290-QA: Flug je Abflug nur einmal planen; Zeitbudget: 7 Tage (672 Ticks) mit 10 Routen unter 10 s (heute ca. 30 s hochgerechnet). Schiff mit beendeter Route darf nicht kolonisieren, ohne die Routenzeile zu loesen (ColonyFlightService, sonst haengt unter MySQL der Tick).
- 2026-12-27 19:55 · Blocked → Ready · 290 done
- 2026-12-27 19:55 · base fc24aaa, branch wip/341
- 2026-12-27 19:55 · Ready → In Progress · delivery started
- 2026-12-27 20:26 · PO: Auslegungen des Dev akzeptiert; Extremfall 10 pendelnde Kleinschiffe 16,8 s je 7 Tage akzeptiert, der Hintergrundlauf (044) macht lange Nachholen selten.
- 2026-12-27 20:26 · In Progress → In QA
- 2026-12-27 20:30 · REJECTED by qa (1/2) · Route pendelt endlos mit unentladbarer Restfracht, Kolonie verhungert, Seite zeigt 'Laeuft'
- 2026-12-27 20:30 · In QA → In Progress · rework loop 1/2
- 2026-12-27 20:36 · In Progress → In QA
- 2026-12-27 20:46 · REJECTED by qa (2/2) · Stilles Warten am Ziel ohne Raumhafen bei 1-4 entladbaren Einheiten, Seite zeigt 'Laeuft'
- 2026-12-27 20:46 · In QA → In Progress · rework loop 2/2
- 2026-12-27 20:54 · In Progress → In QA
- 2026-12-27 21:02 · In QA → In Acceptance · QA pass (3): 2259 PHP, 42 JS; 360 px in QA 1 geprueft, Vorlagen seither unveraendert
- 2026-12-27 21:02 · In Acceptance → Done
