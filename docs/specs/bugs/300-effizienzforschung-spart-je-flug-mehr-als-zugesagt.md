---
title: "Effizienzforschung spart je Flug mehr als zugesagt"
date: 2026-12-24
description: "Verbrauch zählt je Tick und schnellere Flüge haben weniger Ticks: bei Stufe 10 spart ein Flug rund 39 statt 20 Prozent."
---

# 300 — Effizienzforschung spart je Flug mehr als zugesagt

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Verbrauch zählt je Tick und schnellere Flüge haben weniger Ticks: bei Stufe 10 spart ein Flug rund 39 statt 20 Prozent.

## Repro Steps

Entfällt.

## Expected vs Actual

Entfällt.

## Root Cause

Entfällt.

## Decisions

### 2026-12-24 · Verbrauch nach Flugzeit ohne Effizienzbonus

Die Effizienzforschung macht Flüge schneller; der Verbrauch richtet sich nach der Flugzeit ohne diesen Bonus und sinkt nur um die Verbrauchskurve. Antriebsstufen (Ionen, Warp usw.) wirken wie bisher. (User)

## Open Questions

Keine

## Acceptance Criteria

- [x] Ein Flug verbraucht bei Effizienzstufe L höchstens den Verbrauch ohne Forschung mal (1 minus Senkung(L)), aufgerundet, mindestens 1; bei Stufe 10 sind es 80 % (Test)
- [x] Tankbedarf, Rückflugreserve, Ankunft, Abbruch und Vorschau verwenden denselben Wert (Test)
- [x] Wiki-Notiz und technische Referenzseite beschreiben das Verhalten

## Manual Verification

Entfällt.

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

Entfällt.

## Status

`Done`

## Learnings

- 2026-12-24 · dev · pitfall · Fleet::getUsedSupplies() rechnet je geflogenem (verkürzten) Tick; nur FlightPlan zu ändern lässt die Ankunft doppelt sparen.

## Progress Log

- 2026-12-24 19:14 · created as Draft
- 2026-12-24 19:14 · Draft → Ready · user agreed 2026-12-24
- 2026-12-24 19:14 · Ready → In Progress · delivery started
- 2026-12-24 19:16 · In Progress → In QA · dev done, 1290 green
- 2026-12-24 19:18 · In QA → In Acceptance
- 2026-12-24 19:18 · In Acceptance → Done
