---
title: "Schiffe auf fremden Planeten nicht festsetzen"
date: 2026-12-25
description: "Aufgelöste Flotten und entladene Vorräte auf fremden Planeten lassen Schiffe für immer festsitzen."
---

# 335 — Schiffe auf fremden Planeten nicht festsetzen

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: fleet
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Auf fremden und freien Planeten lässt sich eine Flotte nicht auflösen, damit kein Schiff festsitzt.

## Context

Eine neue Flotte braucht einen eigenen Planeten. Wird eine Flotte anderswo aufgelöst, starten die Schiffe nie
wieder (QA-Befund aus 328, [Flotten](../../development/reference/fleets.md)).

## Decisions

### Auflösen verboten (2026-12-25, User)

Verworfen: einzelne Schiffe dürfen allein heimfliegen.

### Gleiche Wege mitgesperrt (2026-12-25, PO)

Dasselbe gilt für das Herausnehmen einzelner Schiffe aus einer Flotte und für jeden anderen Weg, der ein Schiff
ohne Flotte auf einem nicht eigenen Planeten zurücklässt. Entladen ist im Command nur auf eigenen Planeten (und
wie bisher an Stationen) erlaubt, so wie es Web und Konsole heute anbieten: Sonst ließe sich der Rückweg-Vorrat
dort abladen.

### Dev-Modell (2026-12-25)

opus: mehrere Wege, ein übersehener setzt Schiffe fest.

### Geprüfte Wege ohne Sperre (PO, 2026-12-27, AC 5)

- `ColonizePlanetCommandService::leaveFleet`: `plan()` verlangt, dass Kolonieschiff und Begleiter an einem eigenen Planeten liegen. Zurückbleibende Schiffe bleiben in ihrer Flotte.
- `ColonyFlightService`: löst Schiffe nur auf eigenen Planeten aus der Flotte; bei der Ankunft erst, nachdem das Ziel in Besitz genommen ist.
- Auflösen (`DisbandFleetCommandService`) und Routenabbruch (`CancelRouteCommandHandler`) sind gesperrt.

## Open Questions

Keine

## Acceptance Criteria

- [x] Auflösen einer Flotte auf einem fremden oder freien Planeten wird mit deutschem Text abgelehnt und ändert nichts, in Web und Konsole (Test).
- [x] Ein Schiff lässt sich dort nicht aus der Flotte nehmen (Test).
- [x] Entladen auf einem nicht eigenen Planeten wird vom Command abgelehnt und ändert nichts (Test).
- [x] Auf eigenen Planeten funktionieren Auflösen und Entladen wie bisher (Test).
- [x] Jeder weitere Weg zu einem Schiff ohne Flotte auf nicht eigenem Planeten ist geprüft und gesperrt oder im Ticket begründet.
- [x] Eine Handelsroute entlädt nur, wenn das Schiff wirklich am Ziel liegt, auch nachdem der Spieler die Flotte woandershin geschickt hat (Test).
- [x] `fleets.md` und Wiki nennen die Regel.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Schiffe befreien, die schon festsitzen | Spielstand der Demo wurde neu angelegt |

## Affected Tests

| Test | What is added |
|------|---------------|
| Flotten-, Fracht-, Web- und Konsolentests | ACs oben |

## Fixtures Needed

Eine Flotte auf einem freien Planeten

## Status

`Done`

## Learnings

- 2026-12-25 · dev · pitfall · CancelRouteCommandHandler löst Schiffe selbst aus der Flotte (ohne DisbandFleetCommand): neue Regeln dafür über Fleet::isAtOwnPlanet().
- 2026-12-25 · dev · fit · right: alle Wege suchen
- 2026-12-25 · doc · fit · right: Sätze per grep finden
- 2026-12-27 · tester · pitfall · Konsolentests mit falscher setInputs-Folge laufen endlos (EOF liefert Default Status): Einzeldatei mit timeout im Container; docker compose run nach Abbruch mit docker stop beenden.
- 2026-12-27 · tester · fit · right: Konsolen-Endlosschleife gefunden
- 2026-12-27 · qa · pitfall · Wiki-Aenderung in docs/wiki/Flotte.md verschluckte den Umbruch zum naechsten Punkt, md_lint merkt es nicht: Wiki-Hunks im Diff lesen.
- 2026-12-27 · qa · fit · right: Entlade- und Ausklinkwege geprueft

## Progress Log

- 2026-12-25 12:48 · created as Draft
- 2026-12-25 13:03 · Draft → Ready · User: Auflösen verboten
- 2026-12-25 13:53 · base bd4aa4a
- 2026-12-25 13:53 · Ready → In Progress · delivery started
- 2026-12-25 13:59 · dev done: Fleet::isAtOwnPlanet; disband, unload, trade cancel/unload guarded; 1715 green; outside scope: LoadCargoCommand without owner check, resume() of single trip
- 2026-12-27 14:05 · In Progress → In QA
- 2026-12-27 14:08 · In QA → In Acceptance · QA pass: 1733 PHP, 42 JS
- 2026-12-27 14:08 · In Acceptance → Done
