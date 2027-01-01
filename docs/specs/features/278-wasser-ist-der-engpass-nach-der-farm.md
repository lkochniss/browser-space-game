---
title: "Wasser ist der Engpass nach der Farm-Verdopplung"
date: 2026-12-24
description: "Bei gleicher Zahl Versorger läuft Nahrung über, während Wasser auf 0 steht."
---

# 278 — Wasser ist der Engpass nach der Farm-Verdopplung

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Auf erdähnlichen Planeten versorgt dieselbe Zahl Versorger Wasser und Nahrung gleich gut; andere Typen bleiben bewusst ungleich.

## Context

Wasseraufbereiter +10 je Tick, Agrarkuppel +12 ([Resources](../../development/reference/resources.md)). Enthält 322.

## Decisions

### Gleichgewicht (2027-01-01, User)

Auf erdähnlichen Planeten sind Wasser und Nahrung gleich, die anderen Planetentypen sorgen bewusst für Ungleichgewicht.

### Umsetzung (2027-01-01, PO)

Der Wasseraufbereiter wird angehoben, bis er auf erdähnlich im Verhältnis zum Verbrauch so viel deckt wie die
Agrarkuppel (bei gleichem Verbrauch also +12). Nahrung und die Faktoren der Typen bleiben.

## Open Questions

Keine

## Acceptance Criteria

- [x] Auf einem erdähnlichen Planeten bleiben bei gleicher Zahl Wasseraufbereiter und Agrarkuppeln und voller Bevölkerung Wasser- und Nahrungsüberschuss im selben Verhältnis zum Verbrauch (Test)
- [x] Die Faktoren der anderen Planetentypen sind unverändert (Test)
- [x] Die Testspiele A bis C laufen, die Meilensteine stehen im Bericht (Code-Durchsicht)
- [x] `resources.md` und die Wiki nennen die neuen Werte (Code-Durchsicht)

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/Resource`, `tests/Planet` | Kriterien oben |

## Fixtures Needed

Erdähnlicher Planet mit voller Bevölkerung.

## Status

`Done`

## Learnings

- 2027-01-01 · dev · pitfall · changing a base yield breaks tests in Tick, Trade, GameState, Building, Common and Playthrough (12 files), incl. forecast tick counts and RoundingCallSitesTest
- 2027-01-01 · dev · fit · right: one-line change, work in expectations

## Progress Log

- 2026-12-24 16:41 · created as Draft
- 2027-01-01 14:09 · Draft → Ready · user decided 2027-01-01
- 2027-01-01 15:55 · base 6611ff8
- 2027-01-01 15:55 · Ready → In Progress · delivery started
- 2027-01-01 16:10 · dev done incl. tests and docs
- 2027-01-01 16:10 · In Progress → In QA
- 2027-01-01 16:25 · In QA → In Acceptance · QA pass 3180
- 2027-01-01 16:25 · In Acceptance → Done · PO accepted, playthroughs run
