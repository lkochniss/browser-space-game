---
title: "Eisenbarren dreimal so schnell"
date: 2026-12-24
description: "Forschung und Kolonieschiff brauchen 550 Barren bei 1 je Tick und Schmelzen-Stufe."
---

# 286 — Eisenbarren dreimal so schnell

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Forschung und Kolonieschiff brauchen 550 Barren bei 1 je Tick und Schmelzen-Stufe.

## Context

Befunde: `docs/development/playthroughs.md`.

## Decisions

### 2026-12-24 · Festlegung

3 Barren je Stufe und Tick. (PO)

## Open Questions

Keine

## Acceptance Criteria

- [x] Eine Eisenschmelze liefert je Stufe und Tick 3 Barren, Eingangsmaterial im bisherigen Verhältnis (Test)
- [x] Wiki-Notiz und technische Referenzseite beschreiben das Verhalten

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

None

## Status

`Done`

## Learnings

- 2026-12-24 · qa · pitfall · RefinementRecipe.inputs zählen je erzeugter Einheit, nicht je outputAmount.

## Progress Log

- 2026-12-24 17:58 · created as Draft
- 2026-12-24 17:58 · Draft → Ready · from playthroughs
- 2026-12-24 18:04 · Ready → In Progress
- 2026-12-24 18:04 · In Progress → In QA · dev done, 1224 green
- 2026-12-24 18:06 · In QA → In Acceptance
- 2026-12-24 18:06 · In Acceptance → Done
