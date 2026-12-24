---
title: "045 — Game-Dashboard (Hauptansicht)"
date: 2026-12-24
description: "Statusseite der Demo: Planet, Rohstoffe, Bevölkerung, Gebäude"
---

# T-045: Game-Dashboard (Hauptansicht)

- **Type**: Feature
- **Epic**: Game UI
- **Domain**: UI
- **Blocked By**: 035, 198
- **FX**: No
- **MIG**: No

## Summary

Statusseite der Demo: Planet, Rohstoffe, Bevölkerung, Gebäude.

## Context

Erste sichtbare Seite mit Spieldaten, entspricht `Status` in der Konsole. Ein fester Spieler, kein Login, keine Tabs, kein Auto-Refresh.

## Decisions

Vorschläge stehen im Context und in den Fragen, entschieden wird im Refinement.

## Open Questions

- Planet-Auswahl bei mehreren Planeten? Empfehlung: alle untereinander.

## Acceptance Criteria

- [ ] Je Planet: Rohstoffe, Bevölkerung, Gebäude mit Level und Fertigstellung, Strom, Lager, Bauschlange, Slots
- [ ] Die Werte stammen aus dem Status-Service der Spielsitzung (Test vergleicht Zahlen)
- [ ] Ohne Spielstand wird der Demo-Spieler angelegt (Test)
- [ ] [manual] Seite zeigt denselben Stand wie die Konsole

## Status

`Draft`

## Progress Log

- 2026-12-24 09:30 · für die erste Web-Demo überarbeitet
