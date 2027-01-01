---
title: "Schrott aus Schlachten, Recycling und größere Bergung"
date: 2027-01-01
description: "Zerstörte Schiffe hinterlassen Schrott je nach Zahl und Größe; das Recyclingzentrum macht daraus Rohstoffe mit Chancen je Schrottart."
---

# 396 — Schrott aus Schlachten, Recycling und größere Bergung

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: POI
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Zerstörte Schiffe hinterlassen Schrott je nach Zahl und Größe; das Recyclingzentrum macht daraus Rohstoffe mit
Chancen je Schrottart.

## Context

Schrott in drei Stufen (`DEBRIS_LOW/MEDIUM/HIGH`), `RecyclingTable` mit gewichteten Chancen und `RecyclingProcessor`
gibt es schon, aber fast nichts erzeugt Schrott: Nester hinterlassen Barren und Stahl, zerstörte Schiffe nichts. Das
Bergungsschiff (500 m³) braucht für ein starkes Nest grob über 20 Fahrten. Siehe
[Buildings](../../development/reference/buildings.md), [POI](../../development/reference/poi.md), 362.

## Decisions

### Schrott und Umwandlung (2027-01-01, User)

Die Menge hängt von der Zahl der zerstörten Schiffe ab, größere Schiffe hinterlassen auch selteneren Schrott. Das
Recyclingzentrum wandelt mit Chancen je Schrottart um: normale Trümmer meist Eisen, Kupfer und Ähnliches, mit geringer
Wahrscheinlichkeit auch etwas Seltenes.

### Erzeugnisse im Loot (2027-01-01, User)

Die Chancen enthalten auch Erzeugnisse, und die Loot-Tabellen werden erweitert (mehr als die heutigen Rohstoffe und Barren).

## Open Questions

- Hinterlassen Nester weiter auch Barren und Stahl, oder nur noch Schrott?
- Zählen auch eigene zerstörte Schiffe?
- Welche Menge je Schiffsklasse, und welche seltenen Stoffe mit welcher Chance? Die heutige Tabelle gibt bei normalen Trümmern kein Kupfer.
- Größeres Bergungsschiff: eine zweite Größe, oder eine Forschung für mehr Laderaum?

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

- 2027-01-01 13:56 · created as Draft
