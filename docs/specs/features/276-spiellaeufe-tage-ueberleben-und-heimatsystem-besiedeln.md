---
title: "Spielläufe: Tage überleben und Heimatsystem besiedeln"
date: 2026-12-24
description: "Wiederholte Partien auf jedem Planetentyp; nachjustieren, bis eine Kolonie mehrere Tage überlebt und Kolonien im eigenen System stehen."
---

# 276 — Spielläufe: Tage überleben und Heimatsystem besiedeln

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

<!-- fill: what changes and why, in two to four sentences -->

## Context

Befunde: `docs/development/playthroughs.md`.

## Decisions

### 2026-12-24 · Auftrag

Spielen, nachjustieren und erneut spielen, bis man mehrere Tage überlebt und Kolonien im eigenen System stehen. (User)

## Open Questions

<!-- fill: questions for the user; must be empty (or "None") before Ready -->

## Acceptance Criteria

- [x] Ein simulierter Lauf vom echten Start hält nach 7 Tagen (672 Ticks) Einwohner auf der Heimat (Test)
- [x] Im selben Lauf steht mindestens eine Kolonie im Heimatsystem mit Einwohnern, 2 Tage nach der Gründung (Test)
- [x] Die Befunde jedes Laufs stehen in `docs/development/playthroughs.md`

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

## Status

`Done`

## Progress Log

- 2026-12-24 16:41 · created as Draft
- 2026-12-24 17:29 · Draft → Ready · time core done
- 2026-12-24 17:29 · base 79f1efd
- 2026-12-24 17:29 · Ready → In Progress · playthroughs on main
- 2026-12-25 05:55 · In Progress → In QA
- 2026-12-25 05:55 · In QA → In Acceptance · test and docs only, no separate QA agent; full suite 1404 green
- 2026-12-25 05:55 · In Acceptance → Done · PO accepted
