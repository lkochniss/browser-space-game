---
title: "Wartende Flotte am Zwischenstopp fliegt je nach Tick-Schritten frueher ab"
date: 2026-12-27
description: "FleetArrivalService versucht wartende Flotten nach dem letzten Tick eines Sprungs erneut; ein langer Sprung weicht von vielen kurzen ab."
---

# 346 — Wartende Flotte am Zwischenstopp fliegt je nach Tick-Schritten frueher ab

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: Fleet
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

<!-- fill: what changes and why, in two to four sentences -->

## Repro Steps

<!-- fill: numbered steps -->

## Expected vs Actual

<!-- fill: expected / actual -->

## Root Cause

<!-- fill: known cause, or "Unknown — part of the work" -->

## Decisions

<!-- fill: one ### per decision taken in refinement, with the rejected alternative and why -->

## Open Questions

<!-- fill: questions for the user; must be empty (or "None") before Ready -->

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

- 2026-12-27 19:38 · created as Draft
- 2026-12-27 19:50 · Aus 290: gleiche Ursache bei Forschung: completeOrders() laeuft vor der Baubuchung; braucht die naechste Forschung eine faellige Abriss-Erstattung, kann der Start abweichen.
