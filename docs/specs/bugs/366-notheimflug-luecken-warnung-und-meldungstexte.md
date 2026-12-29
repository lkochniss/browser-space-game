---
title: "Notheimflug: Luecken, Warnung und Meldungstexte"
date: 2026-12-29
description: "Zwei Wege bleiben ohne Heimflug, Fracht verfaellt ohne Vorwarnung, zwei Meldungen fuehren in die Irre (QA 358)."
---

# 366 — Notheimflug: Luecken, Warnung und Meldungstexte

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: Trade
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

<!-- fill: what changes and why, in two to four sentences -->

## Repro Steps

1. Nach einem Notheimflug auf einer selbst leeren eigenen Kolonie liegen.
2. Oder: an einer leeren Kolonie die Flotte auflösen und neu bilden (`departedAt` wird NULL).

## Expected vs Actual

Erwartet laut 358: Kein Schiff bleibt für immer stehen. Ist (aus dem Code gelesen, nicht nachgestellt): In beiden Fällen zählt die Flotte nie als festsitzend.

## Root Cause

<!-- fill: known cause, or "Unknown — part of the work" -->

## Decisions

<!-- fill: one ### per decision taken in refinement, with the rejected alternative and why -->

## Open Questions

- Soll vor dem Frachtverlust eine Warnung mit Restzeit erscheinen (`strandedSince` wird nirgends angezeigt)?
- Sollen absichtlich geparkte Flotten (Kriegsschiffe, beladene Transporter) an einer leeren eigenen Kolonie auch heimfliegen?
- Meldung am Ziel einer Route: "Schiffe tanken nur auf deinen eigenen Planeten" ist an eigenen Kolonien irreführend (`RefusalText`), ebenso der Tank-Text, wenn nur der Laderaum zu klein ist (`RoundTripPlanner`).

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

- 2026-12-29 13:33 · created as Draft
