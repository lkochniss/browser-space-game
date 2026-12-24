---
title: "Gemeinsame Spielsitzung für Konsole und Web"
date: 2026-12-24
description: "Spieler-Bootstrap, Zeit vorspulen und Status-Daten aus InteractiveDemoCommand in Services ziehen, die Web und Konsole nutzen"
---

# 198 — Gemeinsame Spielsitzung für Konsole und Web

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: Web Demo
- **Domain**: Demo
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Spieler-Bootstrap, Zeit vorspulen und Status-Daten aus InteractiveDemoCommand in Services ziehen, die Web und Konsole nutzen.

## Context

`InteractiveDemoCommand` (rund 1750 Zeilen) enthält selbst Logik: Bootstrap mit Startguthaben, die Reihenfolge von TickEngine und fünf globalen Services beim Vorspulen, das Zusammensuchen der Statusdaten. Ein Web-Controller müsste das kopieren. Siehe [demo.md](../../development/reference/demo.md) und [Handbuch](../../development/HANDBOOK.md).

## Decisions

### Nur herausziehen, nichts ändern

Vorschlag: reine Umstrukturierung. Verhaltensfehler haben eigene Tickets. Verworfen: gleich mit dem Zeitkern neu bauen (verzögert die Demo).

### Spieler als Parameter

Vorschlag: Services bekommen die Spieler-ID, nur der Demo-Einstieg kennt den festen Spieler.

## Open Questions

None

## Acceptance Criteria

- [ ] Ein Service liefert den festen Demo-Spieler und legt ihn mit Startguthaben an, falls er fehlt (Test für beides)
- [ ] Ein Service "Zeit vorspulen" ruft TickEngine und alle globalen Tick-Services in heutiger Reihenfolge auf und liefert die Zähler (Test)
- [ ] Ein Service liefert Status je Planet (Rohstoffe, Bevölkerung, Gebäude mit Fertigstellung, Strom, Lager, Queue, Slots) als View-Objekt ohne Konsolen-Formatierung (Test)
- [ ] Die Konsole nutzt diese Services, Menü und Ausgaben bleiben unverändert (bestehende Tests grün, Smoke-Test Status und Tick Forward)
- [ ] Kein Spielaktions-Code liegt nur im Konsolen-Command

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|
| PHPUnit je AC | siehe ACs |

## Fixtures Needed

Werden im Refinement festgelegt.

## Status

`Draft`

## Progress Log

- 2026-12-24 09:30 · created as Draft
