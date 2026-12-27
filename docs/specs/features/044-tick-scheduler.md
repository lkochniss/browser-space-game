---
title: "044 — Tick-Scheduler — Background-Worker"
date: 2026-12-24
description: "Tick-Scheduler als Wecker für advanceTo"
---

# T-044: Tick-Scheduler — Background-Worker

- **Type**: Feature
- **Epic**: Web Layer & Auth
- **Domain**: Tick
- **Blocked By**: 341
- **FX**: No
- **MIG**: No
- **Dev Model**: opus

## Summary

Ein Hintergrundlauf bucht fällige Ticks, auch wenn kein Spieler etwas tut: eingestellte Handelsrouten und die Produktion laufen bei Abwesenheit weiter.

## Context

Heute bucht nur ein Zeitsprung (Web-Knöpfe, Konsole "Tick Forward") die Ticks; ein Seitenaufruf allein tut nichts. `TimeAdvanceService` ist der einzige Aufrufer von `WorldTickService::advanceTo()`. Referenz: [Tick](../../development/reference/tick.md), [Architektur-Review](../../development/architecture-review-2026-12-24.md). `advanceTo()` wertet Teleskop und Forschung nur für den übergebenen Spieler aus, der Lauf muss alle Spieler bedienen.

## Decisions

### 2026-12-27 · Routen laufen auch bei abwesenden Spielern
Eingestellte Routen laufen ohne Spieleraktion (User). Dafür der Hintergrundlauf; Verbrauch und Hunger laufen dabei ebenfalls in Echtzeit weiter.

### 2026-12-27 · Form
(PO) Command `app:world:advance`, mit `--loop=<Sekunden>` als Dauerläufer; die Demo startet ihn neben dem Webserver. Kein Pausenschalter in diesem Ticket. Ein Fehler in einem Lauf beendet die Schleife nicht.

### 2026-12-27 · Zielbild
Das Spiel läuft im Browser mit einer Serverzeit für alle (User). Routen und später Gouverneure automatisieren den Spielbetrieb. Der Lauf ist dafür die Grundlage; Zeitsprünge bleiben vorerst als Testwerkzeug.

### Dev-Modell
opus: Nebenläufigkeit zwischen Lauf, Web und Konsole auf SQLite.

## Open Questions

None

## Acceptance Criteria

- [x] `app:world:advance` bucht alle fälligen Ticks bis jetzt, ohne die Weltuhr vorzustellen (Test).
- [x] Ohne Spieleraktion liefert eine eingestellte Handelsroute nach Ablauf der Zeit ihre Ware (Test).
- [x] Forschung und Teleskop werden für alle Spieler verarbeitet (Test mit zwei Spielern).
- [x] Zwei gleichzeitige Läufe, auch Lauf und Web-Aktion, verarbeiten keinen Tick doppelt und enden ohne Fehlerseite (Test).
- [x] Nach einem Ausfall werden verpasste Ticks nachgeholt, auch mehr als 768 über mehrere Durchläufe (Test).
- [x] Mit `--loop` läuft der Command weiter, auch wenn ein Durchlauf fehlschlägt, und protokolliert den Fehler (Test).
- [x] Die Demo startet den Lauf mit; Handbuch oder README nennt den Befehl.
- [x] Volle Suite grün; Referenz und Spielerwiki sagen, dass die Welt bei Abwesenheit weiterläuft.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Welt pausieren | eigenes Ticket, falls gewünscht |
| Messenger, Cron-Einrichtung auf einem Server | Deploy |

## Fixtures Needed

Spielstand mit zwei Kolonien und einer Route; Uhr ohne Zeitsprung weitergestellt.

## Status

`Done`

## Learnings

- 2026-12-27 · dev · pitfall · SQLite-Transaktionen mit Schreiben beginnen (claim/lock); Doctrine schreibt absolute Bestaende: jede Aktion unter WorldLock, in der Konsole ueber InteractiveDemoCommand::dispatch().
- 2026-12-27 · dev · gap · Ticket nannte nur doppelte Ticks; verlorene Aenderungen durch Web/Konsole waren der groessere Teil.
- 2026-12-27 · dev · fit · right: Sperren und veraltete Entities
- 2026-12-27 · qa · pitfall · PHP-Image stoppt mit SIGQUIT: Startskripte muessen QUIT mit abfangen; app:demo:run --no-interaction endet nie.
- 2026-12-27 · qa · fit · right: Sperren, SQLite

## Progress Log

- 2026-12-24 09:30 · für die erste Web-Demo überarbeitet
- 2026-12-27 20:12 · Draft → Blocked
- 2026-12-27 21:02 · Blocked → Ready · 341 done
- 2026-12-27 21:20 · base c82dd7a, branch wip/044
- 2026-12-27 21:20 · Ready → In Progress · delivery started
- 2026-12-27 21:47 · PO: nach Countdown kann die Seite einen Flug bis 5 s lang noch als laufend zeigen; akzeptiert.
- 2026-12-27 21:47 · In Progress → In QA
- 2026-12-27 22:00 · PO nach QA: QUIT im Startskript abgefangen, Meldung zum Nachholen angepasst. Nit DemoSession-Upgrade (Lesen vor Schreiben) bleibt.
- 2026-12-27 22:02 · In QA → In Acceptance · QA pass: 2307 PHP, 42 JS
- 2026-12-27 22:02 · In Acceptance → Done
