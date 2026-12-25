---
title: "Kolonieschiff wartet fuer immer an einem Zwischenstopp"
date: 2026-12-25
description: "Kolonien ohne Sauerstoff lassen ein Kolonieschiff dauerhaft warten; in 7 von 8 Laeufen hing der Flug noch bei Tick 1100 (Spiellauf 2026-12-25)."
---

# 317 — Kolonieschiff wartet fuer immer an einem Zwischenstopp

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: planet
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Ein Kolonieschiff wird mit Zwischenstopps losgeschickt, obwohl an einem Stopp der Vorrat zum
Tanken fehlt, und wartet dann dauerhaft (7 von 8 Spielläufen). Der Start wird künftig sofort
abgelehnt.

## Context

Seit T-307 wartet eine Flotte an einem Stopp ohne Vorrat. Stopp-Kolonien ohne Sauerstoff füllen
sich nicht von selbst. Befund in [Spielläufe](../../development/playthroughs.md), Code in
[Flotten](../../development/reference/fleets.md#zwischenstopps-t-307).

## Decisions

### Beim Start ablehnen (2026-12-25, User)

Reicht an einem Stopp der Vorrat nicht, wird der Kolonieflug nicht gestartet. Verworfen: Vorräte
für die ganze Route mitnehmen; Kolonien selbst Sauerstoff geben.

### Umfang (2026-12-25, PO)

Gilt für Kolonieschiffe. Geprüft wird der Bestand beim Start, spätere Produktion zählt nicht. Gibt es
eine andere Route, deren Stopps genug haben, wird die schnellste davon genommen. Normale Flotten
warten weiter (Vorgabe aus T-307, sie lassen sich abbrechen und versorgen).

### Dev-Modell (2026-12-25)

opus: Routenwahl und Kolonisation.

## Open Questions

Keine

## Acceptance Criteria

- [x] Fehlt an einem Stopp der schnellsten Route Vorrat zum Tanken und gibt es keine andere versorgte
      Route, wird der Kolonieflug abgelehnt; Meldung nennt Planet und fehlende Rohstoffe, Bestände,
      Schiff und Tank bleiben unverändert (Test).
- [x] Vorschau und Start lehnen mit demselben Grund ab, in Konsole und Web (Test).
- [x] Gibt es eine langsamere Route mit genug Vorrat an allen Stopps, wird sie genommen (Test).
- [x] Mit genug Vorrat an allen Stopps kommt das Schiff ohne Warten an (Test über mindestens 2 Stopps).
- [x] Normale Flotten starten und warten wie bisher (Test).
- [x] `fleets.md` und die Wiki-Notizen zu Flotte und Kolonisationsschiff beschreiben die Regel.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Vorrat, der während des Flugs verbraucht wird | das Schiff wartet wie bisher und lässt sich abbrechen |
| Rückweg nach Abbruch ohne Vorrat | eigenes Ticket, falls es noch vorkommt |

## Affected Tests

| Test | What is added |
|------|---------------|
| `FlightRouteTest`, Kolonie- und Web-Tests | ACs oben |

## Fixtures Needed

Zwei Routen zum selben Ziel: die schnellere mit einem Stopp ohne Sauerstoff.

## Status

`Done`

## Learnings

- 2026-12-25 · dev · pitfall · continueRoute() sucht an jedem Stopp neu: die Wahl einer versorgten Route muss auch in routeFor() gelten; Suche muss Zeit, Tank und besuchte Stopps vergleichen.
- 2026-12-25 · dev · fit · right: Routensuche, opus gerechtfertigt
- 2026-12-25 · doc · fit · right: klare Abschnittsliste
- 2026-12-25 · tester · fit · right: Tankrechnung und Routen
- 2026-12-25 · qa · fit · right: Routensuche
- 2026-12-25 · qa · pitfall · Vorratsprüfung reserviert nichts: parallele Kolonieflüge oder Verbrauch am Stopp lassen ein Schiff trotzdem warten.

## Progress Log

- 2026-12-25 05:55 · created as Draft
- 2026-12-25 06:20 · Draft → Ready · User: beim Start ablehnen
- 2026-12-25 06:43 · base b0953d0
- 2026-12-25 06:43 · Ready → In Progress · delivery started
- 2026-12-25 06:50 · dev done: suppliedRoute() at launch and per stop; 1491 green
- 2026-12-25 06:56 · tests: AC1-5 mapped, 1498 green; docs committed
- 2026-12-25 06:56 · In Progress → In QA
- 2026-12-25 06:59 · In QA → In Acceptance · QA pass: 1498 green
- 2026-12-25 06:59 · In Acceptance → Done · PO accepted
