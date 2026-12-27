---
title: "Handelsrouten im Web anlegen und verwalten"
date: 2026-12-27
description: "Weder Web noch Konsole zeigen Handelsrouten; ohne Oberfläche kann ein Spieler Kolonien mit knappen Versorgern (338) und Industriewelten (340) nicht beliefern."
---

# 341 — Handelsrouten im Web anlegen und verwalten

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: Trade
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

<!-- fill: what changes and why, in two to four sentences -->

## Context

Keine Oberfläche ruft die Routen-Commands auf ([Handel](../../development/reference/trade.md)). Aus 312: `TradeRouteProcessor::waitingCause()` liefert den Wartegrund, die Oberfläche muss ihn zeigen. Aus 240: Einzelfahrt und Dauerroute unterscheiden.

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

- 2026-12-27 16:20 · created as Draft
