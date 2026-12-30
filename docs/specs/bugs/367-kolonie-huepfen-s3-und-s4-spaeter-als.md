---
title: "Kolonie-Huepfen: S3 und S4 spaeter als vor 0.5.0-Tagesstand"
date: 2026-12-29
description: "Messlauf 2026-12-29: A Median 75/127 statt 68/118, B 80/132 statt 73/118, C 75/144 statt 68/143; Ursache liegt vor 358 und 349."
---

# 367 — Kolonie-Huepfen: S3 und S4 spaeter als vor 0.5.0-Tagesstand

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: Balance
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

<!-- fill: what changes and why, in two to four sentences -->

## Repro Steps

<!-- fill: numbered steps -->

## Expected vs Actual

Erwartet: nicht langsamer als zuletzt gemessen. Ist: siehe [Spiellauf 2026-12-29](../../development/playthroughs/2026-12-29-1-kolonie-huepfen.md).

## Root Cause

<!-- fill: known cause, or "Unknown — part of the work" -->

## Decisions

<!-- fill: one ### per decision taken in refinement, with the rejected alternative and why -->

## Open Questions

- Welches Ticket (353, 357, andere) verursacht die Verlangsamung, und ist sie gewollt?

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

- 2026-12-29 15:42 · created as Draft
- 2026-12-30 10:36 · Messung 2026-12-30: Sprung kommt allein aus 357 (84d4f5c = 56c66e3, 7038082 = eda4b7b). Spalte zaehlt ab S1 (Report.php:146); ab Spielstart ist der Median nach 357 nirgends langsamer: S1 333->312, S3 A 379->371, B 386->385, C 375->360; S4 A 436->428, B 450->448, C 454->453. Einzelne Spiele hoechstens 2 Ticks spaeter. Altes Skript laeuft auf neuem Stand nicht (0 Aktionen).
