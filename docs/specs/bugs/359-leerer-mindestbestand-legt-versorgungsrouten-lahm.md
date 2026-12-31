---
title: "Leerer Mindestbestand legt Versorgungsrouten lahm"
date: 2026-12-28
description: "Die Vorgabe (Bedarf fuer 96 Ticks) uebersteigt ab rund 215 Einwohnern das Grundlager; die Route faehrt nie (Nachtlauf D3)."
---

# 359 — Leerer Mindestbestand legt Versorgungsrouten lahm

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: Trade
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Die Vorgabe des Mindestbestands ist ab etwa 215 Einwohnern groesser als das Grundlager, die Route faehrt dann nie.

## Repro Steps

1. Kolonie mit ueber 215 Einwohnern und Grundlager als Quelle.
2. Route ohne eigenen Mindestbestand anlegen.

## Expected vs Actual

Erwartet: die Route faehrt. Tatsaechlich: sie wartet fuer immer.

## Root Cause

`CreateTradeRouteCommandService::withReserves()` nimmt `supplyNeed()` (96 Ticks Bedarf) ohne Blick auf die Lagergrenze.

## Decisions

### Vorgabe deckeln (2026-12-31, User)

Hoechstens die halbe Lagergrenze der Quelle; eigene Eingaben bleiben (verworfen: kuerzere Vorgabe, nur warnen).

### Dev-Modell

sonnet: eine Stelle plus Anzeige der Vorgabe.

## Open Questions

None

## Acceptance Criteria

- [ ] Die Vorgabe ist das Minimum aus Tagesbedarf und halber Lagergrenze (abgerundet) der Quelle, in beiden Richtungen und bei Routen mit Tagesmenge.
- [ ] Ein eingegebener Mindestbestand bleibt unveraendert, auch 0.
- [ ] Web und Konsole zeigen beim Anlegen die gedeckelte Vorgabe.
- [ ] Eine Route ab einer Kolonie mit 300 Einwohnern und vollem Grundlager faehrt.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Bestehende Routen | behalten ihren Wert |
| Mindestbestand des Gouverneurs | eigene Regel |

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/Trade/` | Vorgabe unter und ueber dem Deckel |

## Fixtures Needed

Quelle mit 300 Einwohnern und eine mit 50.

## Status

`In Progress`

## Progress Log

- 2026-12-28 03:44 · created as Draft
- 2026-12-31 15:51 · Draft → Ready · mit dem User verfeinert
- 2026-12-31 17:10 · base 53c52c3
- 2026-12-31 17:10 · Ready → In Progress · delivery started
