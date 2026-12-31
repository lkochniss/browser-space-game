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
- **Blocked By**: 372
- **Dev Model**: opus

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
Bauplätze. Verworfen: feste höhere
Obergrenze. (User)

### 2026-12-31 · Erst messen

Umsetzen erst nach der Messung aus 372, jeder Planet verteuert den Welt-Tick. (PO)

### 2026-12-31 · Logistik nur noch Bauplätze

Planetenplätze kommen aus der neuen Forschung (und dem Sternentor, 279). `logistics_1` gibt keine mehr. Vorhandene
Kolonien über dem neuen Limit bleiben, neue gehen erst wieder darunter. Verworfen: beides behalten. (User)

### 2026-12-31 · Tempo

Etwa 20 Planeten nach einem Monat, 50 nach einem halben Jahr, 100 nach gut einem Jahr. (User)

### 2026-12-31 · Kosten statt Dauer bremsen

Es läuft nur eine Forschung gleichzeitig. Darum dauert keine Stufe länger als 24 Stunden, das Tempo steuern die
Kosten. (PO)

### Dev-Modell

opus: Kostenkurve über hundert Stufen und geändertes Limit an mehreren Stellen.

### Dev-Hinweise

- `ResearchTree` mit `maxLevel = null`; der Faktor 1,6 der übrigen unbegrenzten Forschungen ist für 95 Stufen viel zu steil.
- `PlayerPlanetCapCalculator` hat `HARD_CAP = 10`.

## Open Questions

None

## Acceptance Criteria

- [ ] Test: Planetenlimit = 5 + Stufe der neuen Forschung (+1 aus Sternentor-Stufe 1); keine harte Grenze bei 10.
- [ ] Test: `logistics_1` ändert das Planetenlimit nicht mehr, gibt aber weiter Bauplätze.
- [ ] Test: ein Spieler mit mehr Kolonien als sein Limit behält alle und kann keine weitere gründen.
- [ ] Test: Stufe 1 ist mit denselben Voraussetzungen wie `logistics_1` erreichbar und nicht teurer.
- [ ] Test: die Kosten steigen mit jeder Stufe bis 95, keine Stufe dauert länger als 24 Stunden.
- [ ] Die Referenz rechnet mit genannten Annahmen zur Produktion je Planet vor, dass 20, 50 und 100 Planeten nach 30,
      180 und 400 Tagen (je ±25 %) erreicht werden, und ein Test rechnet dieselbe Tabelle aus den Kosten nach.
- [ ] Die Beschreibungen beider Forschungen im Spiel und `docs/wiki/` nennen genau, was sie geben.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Verwaltung vieler Planeten | 254, 258 |
| Laufzeit des Ticks bei vielen Planeten | 372 |

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/Planet/`, `tests/Research/` | Limit, Kostenkurve |
| Tests zu 279 und `logistics_1` | Erwartung an das Limit anpassen |

## Fixtures Needed

Spieler mit 8 Kolonien und `logistics_1` Stufe 3.

## Status

`Blocked`

## Progress Log

- 2026-12-31 07:18 · created as Draft
- 2026-12-31 07:20 · Draft → Blocked · ACs fertig, wartet auf Messung in 372
