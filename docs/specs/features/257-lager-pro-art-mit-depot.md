---
title: "Lager pro Art mit Depot"
date: 2026-12-24
description: "Fünf getrennte Lagerarten; ein Depot-Gebäude vergrößert je Stufe eine davon."
---

# 257 — Lager pro Art mit Depot

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Alle Güter teilen sich ein Lager; Erz verdrängt Wasser und Nahrung und die Kolonie stirbt. Jede Lagerart bekommt eine eigene Grenze.

## Context

Blockiert 255 (große Vorkommen). Bestände laufen seit 213 über `StockLedger`; siehe [Resources](../../development/reference/resources.md).

## Decisions

### 2026-12-24 · Fünf Lagerarten

Wassertank (Wasser, Flüssiges), Gasbehälter (Sauerstoff, Gase), Kühllager (Nahrung), Schüttgutlager (Erze, Kohle, Silizium, Trümmer), Lagerhaus (Barren, Erzeugnisse). Verworfen: drei Arten. (User)

### 2026-12-24 · Depot statt fünf Gebäude

Ein Depot belegt 2 Bauplätze. Beim Bau und bei jeder Ausbaustufe wählt man, welche Lagerart wächst. Jede Art hat ein Grundlager ohne Gebäude. Verworfen: ein Gebäude je Art (Bauplätze); ein Lager, das alles vergrößert. (User)

### 2026-12-24 · Bevölkerung

Menschen auf Planeten brauchen nur Wohnraum (HUB-Grenze) und belegen kein Lager. (PO, dem User als Annahme genannt)

### 2026-12-24 · Umsetzung

Das bisherige Lagerhaus-Gebäude wird zum Depot; mehrere Depots bleiben erlaubt. Stufen vorhandener Lagerhäuser zählen als Schüttgutlager, zu viele belegte Plätze werden geduldet. Fracht von Schiffen und Stationen bleibt ein gemeinsames Volumen. Kapazitäten legt der Dev fest und dokumentiert sie. (PO)

## Open Questions

None

## Acceptance Criteria

- [ ] Jeder Rohstoff gehört genau einer Lagerart, die Grenze gilt je Art (Test)
- [ ] Ein volles Schüttgutlager hält Wasser-, Nahrungs- und Sauerstoffproduktion nicht an (Test, schlägt ohne Fix fehl)
- [ ] Bau und Ausbau des Depots vergrößern genau die gewählte Art; Abbruch nimmt die Wahl zurück, ein laufender Ausbau wirkt auf alter Stufe (Test)
- [ ] Bevölkerung auf Planeten belegt kein Lagervolumen (Test)
- [ ] Bestehende Spielstände laden ohne Verlust von Beständen (Test)
- [ ] Die Konsolen-Demo zeigt Belegung je Art und fragt die Art beim Bau und Ausbau ab (Test)
- [ ] Vom echten Start ohne Demo-Guthaben bleibt Labor Stufe 2 erreichbar (Test)
- [ ] Wiki-Notiz unter `docs/wiki/` und technische Referenzseite beschreiben Lagerarten und Depot

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

Volles Schüttgutlager neben leeren Versorgungslagern; alter Spielstand mit Lagerhäusern.

## Status

`In Progress`

## Learnings

- 2026-12-24 · dev · pitfall · Getrennte Arten schützen nur die Versorgung: im Schüttgut blockiert das erste Erz die späteren; Lagerregeln immer gegen die großen Vorkommen (255) prüfen.
- 2026-12-24 · dev · fit · right: Konflikt erst in der Simulation sichtbar

## Progress Log

- 2026-12-24 12:57 · created as Draft
- 2026-12-24 12:57 · Draft → Ready · refined with user: five kinds, depot
- 2026-12-24 12:57 · base 4346fd1
- 2026-12-24 12:57 · Ready → In Progress · delivery started
- 2026-12-24 13:07 · dev done: five storage kinds, depot; 255 chain still fails, ores crowd each other
