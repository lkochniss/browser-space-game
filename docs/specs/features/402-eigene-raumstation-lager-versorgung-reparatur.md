---
title: "Eigene Raumstation: Lager, Versorgung, Reparatur"
date: 2027-01-01
description: "Eine übernommene Station ist Umschlagplatz, Tankstelle und Werft im fremden System."
---

# 402 — Eigene Raumstation: Lager, Versorgung, Reparatur

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: POI
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Eine übernommene Station ist Umschlagplatz, Tankstelle und Werft im fremden System.

## Context

Stationen gibt es als POI ([POI](../../development/reference/poi.md)); übernommen werden sie nach 175.

## Decisions

### Nutzen (2027-01-01, User)

Lager und Umschlag, Tanken und Vorräte, Reparatur. Später Handel (403). Handel mit NPC-Flotten und Spielern gibt es nur
an Stationen, nicht an Planeten.

### Werte (2027-01-01, PO)

Lager 2000 m³. Tanken und Vorräte aus dem Stationslager. Reparatur wie an der Werft (392), bezahlt aus dem
Stationslager, Aufschlag keiner.

## Open Questions

Keine

## Acceptance Criteria

- [ ] Transporter und Handelsrouten laden und entladen an der eigenen Station, 2000 m³ Grenze (Test)
- [ ] Flotten im System füllen Vorräte aus dem Stationslager, der Flug rechnet damit (Test)
- [ ] Beschädigte Schiffe am Standort lassen sich reparieren, Kosten aus dem Stationslager (Test)
- [ ] Konsole und Web zeigen Lager, Laden, Tanken und Reparatur (Test)
- [ ] `poi.md`, `trade.md`, `ships.md` und die Wiki beschreiben es (Code-Durchsicht)

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/POI`, `tests/Trade`, `tests/Ship` | Kriterien oben |

## Fixtures Needed

Eigene Station im fremden System.

## Status

`Ready`

## Progress Log

- 2027-01-01 14:10 · created as Draft
- 2027-01-01 14:11 · Draft → Ready · user decided 2027-01-01
