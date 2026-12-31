---
title: "Forschung fuer mehr Planeten ohne Stufengrenze"
date: 2026-12-31
description: "Eigene Forschung hebt das Planetenlimit mit steigenden Kosten an; weiches Limit um 100 Planeten."
---

# 373 — Forschung fuer mehr Planeten ohne Stufengrenze

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Heute ist bei 5 bis 8 Planeten hart Schluss. Eine eigene Forschung ohne Stufengrenze macht daraus ein weiches Limit, mit
etwa 100 Planeten als Langzeitziel.

## Context

`PlayerPlanetCapCalculator`: 5 plus Stufe von `logistics_1` (höchstens 3), harte Grenze 10. `logistics_1` gibt auch
Bauplätze, ihre Beschreibung im Spiel nennt nur diese
([planets](../../development/reference/planets.md), [research](../../development/reference/research.md)).

## Decisions

### 2026-12-31 · Eigene Forschung

Eine eigene Forschung nur für Planetenplätze, ohne Stufengrenze, mit stark steigenden Kosten. Logistik bleibt für die
Bauplätze, ihre Beschreibung nennt künftig auch die Planeten, falls sie diese weiter gibt. Verworfen: feste höhere
Obergrenze. (User)

### 2026-12-31 · Erst messen

Umsetzen erst nach der Messung aus 372, jeder Planet verteuert den Welt-Tick. (PO)

## Open Questions

- Behält Logistik ihre bis zu 3 Planetenplätze?
- Kostenkurve: nach wie viel Spielzeit sollen 20, 50 und 100 Planeten erreichbar sein?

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

- 2026-12-31 07:18 · created as Draft
