---
title: "Bauaufträge vormerken"
date: 2026-12-28
description: "Ein zusaetzlicher vorgemerkter Bauauftrag, per Forschung bis 5; startet von selbst, sobald er kann."
---

# 365 — Bauaufträge vormerken

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: Planet
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Bauaufträge lassen sich vormerken und starten von selbst, sobald sie können. So kommt auch ein Spieler voran, der selten vorbeischaut.

## Context

Die heutige Bauschlange sind gleichzeitig laufende Aufträge (3, bis 8 durch HQ und Forschung, [buildings.md](../../development/reference/buildings.md#bau-queue-t-094-foundation)). Warten lassen sich nur Forschungen ([research.md](../../development/reference/research.md#warteschlange-t-303)).
Anlass: Im Testskript braucht ein täglicher Spieler 25 Tage zum Hyperantrieb, ein Spieler mit 8-Stunden-Takt 9, bei etwa gleich vielen Besuchen.

## Decisions

### Umfang (2026-12-28, User)

Zuerst ein vorgemerkter Bauauftrag, durch Forschung bis 5; wenig später auf 2 Plätze am Anfang geändert (siehe unten).

### Nur ein Bau gleichzeitig (2026-12-28, User)

Die heutige Bauschlange (3 bis 8 gleichzeitig) entfällt. Es baut immer nur ein Gebäude, weitere warten in der Warteschlange. Die Warteschlange hat am Anfang 2 Plätze, Forschung erweitert sie bis höchstens 5. Eine sehr teure letzte Stufe erlaubt zwei Gebäude gleichzeitig.

### Bestätigt beim Spieltest (2027-01-01, User)

Drei gleichzeitige Bauten fühlen sich nicht wie eine Bauschlange an und entwerten die spätere Forschung für zwei parallele Bauten. Erwartet: am Anfang 3 Aufträge hintereinander, per Forschung höchstens 6, als letzte, sehr teure Stufe 2 gleichzeitig.
(PO-Lesart) Das sind 1 laufender plus 2 wartende Aufträge, höchstens 1 plus 5.

## Open Questions

- HQ-Bonus und `logistics_1` geben heute Bauplätze in der Bauschlange: Was bringen sie stattdessen? Belegt ein Abriss den einen Bauplatz?
- Je Planet oder einer für den ganzen Spieler? Vorschlag: je Planet.
- Welche Forschung? Vorschlag: eine neue mit 4 Stufen, je +1.
- Bezahlt beim Start oder beim Vormerken? Vorschlag: beim Start, wie bei Forschung.
- Kann der erste Eintrag nicht starten: warten alle (wie Forschung) oder darf der nächste vor?

## Acceptance Criteria

<!-- fill: every AC measurable and testable; tag human-only checks with [manual] -->

- [ ] 

## Manual Verification

<!-- fill: "None", or which [manual] ACs block this ticket, or which checks moved to the collected manual-run ticket NNN -->

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

<!-- fill: "None" or the data that makes the tests prove something -->

## Progress Log

- 2026-12-28 11:22 · created as Draft
- 2027-01-01 · Spieltest: User vermisst die Bauschlange, Entscheidung von 2026-12-28 bestätigt.
