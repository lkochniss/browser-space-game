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
- **Dev Model**: sonnet
- **FX**: No
- **MIG**: No

## Summary

Statusseite der Demo: Planet, Rohstoffe, Bevölkerung, Gebäude.

## Context

Erste sichtbare Seite mit Spieldaten, entspricht `Status` in der Konsole. Ein fester Spieler, kein Login, keine Tabs, kein Auto-Refresh.

## Decisions

### 2026-12-24 · Optik

Dunkles, schlichtes Weltraum-Layout mit Tailwind, Karten und Tabellen, Deutsch, auf dem Handy nutzbar. Verworfen: Konsolen-Optik; ungestaltet. (User)

### 2026-12-24 · Mehrere Planeten

Alle Planeten untereinander. Verworfen: Auswahlliste (für die Demo unnötig).

## Open Questions

None

## Acceptance Criteria

- [x] Je Planet: Rohstoffe, Bevölkerung, Gebäude mit Level und Fertigstellung, Strom, Lager, Bauschlange, Slots
- [x] Die Werte stammen aus dem Status-Service der Spielsitzung (Test vergleicht Zahlen)
- [x] Ohne Spielstand wird der Demo-Spieler angelegt (Test)

## Status

`Done`

## Learnings

- 2026-12-24 · dev · pitfall · Keine eigene Testmethode status(): kollidiert mit TestCase::status() und bricht paratest ab.
- 2026-12-24 · dev · fit · right: Anzeige
- 2026-12-24 · po · aha · 360-px-Prüfung per Windows-Chrome headless mit iframe-Rahmen. Warnungen auf der Planetenkarte wiederholen die lange Planeten-ID.
- 2026-12-24 · qa · fit · right: Anzeige

## Progress Log

- 2026-12-24 09:30 · für die erste Web-Demo überarbeitet
- 2026-12-24 10:57 · Draft → Blocked
- 2026-12-24 16:44 · Blocked → Ready · blockers done
- 2026-12-24 16:44 · base e7792be
- 2026-12-24 16:44 · Ready → In Progress · delivery started, lean mode
- 2026-12-24 16:46 · In Progress → In QA · dev done, 1169 green
- 2026-12-24 16:49 · In QA → In Acceptance · QA pass: 1169; PO screenshot 360px ok
- 2026-12-24 16:49 · In Acceptance → Done
