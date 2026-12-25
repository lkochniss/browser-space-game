---
title: "Handelsrouten laufen im Spiel nie"
date: 2026-12-24
description: "TradeRouteProcessor wird weder vom Welt-Tick noch sonst aufgerufen; beim Anschließen zählt eine wartende Route außerdem bei jedem Lauf eine Fahrt."
---

# 290 — Handelsrouten laufen im Spiel nie

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: None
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

- 2026-12-24 18:21 · created as Draft

Aus QA 295: Beim Anschließen auch ablehnen, was weiter als die Sprungweite liegt (CreateTradeRouteCommandService), und den Pausengrund nennen.
- 2026-12-25 13:52 · Aus 333-QA: bei vollem Ziellager pendelt die Route weiter, lädt nach und verbraucht Vorräte; sie soll warten.
