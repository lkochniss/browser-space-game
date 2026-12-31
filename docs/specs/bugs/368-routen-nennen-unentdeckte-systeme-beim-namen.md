---
title: "Routen nennen unentdeckte Systeme beim Namen"
date: 2026-12-30
description: "Flottenvorschau und Konsole nennen bei Wegen mit mehreren Spruengen auch unentdeckte Systeme; die Kolonievorschau versteckt sie (Befund aus 363)."
---

# 368 — Routen nennen unentdeckte Systeme beim Namen

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: Galaxy
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Flottenvorschau und Konsole nennen bei Wegen mit mehreren Spruengen auch unentdeckte Systeme beim Namen.

## Repro Steps

1. Flug ueber ein noch nicht entdecktes System planen.
2. Die Etappen lesen.

## Expected vs Actual

Erwartet: "Sprung zum Rand eines unentdeckten Systems". Tatsaechlich: der Name.

## Root Cause

`InteractiveDemoCommand::segmentLabel()` prueft die Kenntnis nicht; `FleetOverviewService::flightPreview()` nur mit `$isKnown`, das nicht jeder Aufrufer uebergibt.

## Decisions

### Wie die Kolonievorschau (2026-12-31, PO)

Gleicher Text ueberall. Zwischen den Spruengen wird nichts Neues entdeckt.

### Dev-Modell

sonnet.

### Dev-Hinweise

- Besser eine Stelle, die die Kenntnis immer prueft, statt eines optionalen Parameters.
- Auch Ablehnungen und Zwischenstopplisten pruefen.

## Open Questions

None

## Acceptance Criteria

- [x] Keine Flugvorschau, Etappenliste oder Ablehnung in Web und Konsole nennt ein System, das der Spieler nicht entdeckt hat.
- [x] Entdeckte Systeme werden weiter benannt.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Flugregeln | nur die Anzeige |

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/GameState/`, `tests/Demo/`, `tests/Controller/` | Weg ueber ein unentdecktes System |

## Fixtures Needed

Route mit zwei Spruengen, mittleres System unentdeckt.

## Status

`Done`

## Learnings

- 2026-12-31 · dev · aha · Flight segment names come only from FleetOverviewService::segmentView(); TradeRouteLoadPlanner::supplyNeed() also drives isShort(), cap the default elsewhere.
- 2026-12-31 · dev · fit · right: two local fixes
- 2026-12-31 · tester · pitfall · Population::grow() stops silently at the cap; setCap() first. A two-jump flight exceeds transport and colony tanks: load supplies as transport cargo.
- 2026-12-31 · tester · fit · right: two-jump fixtures
- 2026-12-31 · qa · fit · right: two local fixes

## Progress Log

- 2026-12-30 11:25 · created as Draft
- 2026-12-31 15:51 · Draft → Ready · mit dem User verfeinert
- 2026-12-31 17:10 · base 3c21fde
- 2026-12-31 17:10 · Ready → In Progress · delivery started
- 2026-12-31 17:21 · dev done, volle Suite 2976 gruen
- 2026-12-31 17:34 · tests: volle Suite 3003 gruen, 43 JS
- 2026-12-31 17:34 · In Progress → In QA
- 2026-12-31 17:35 · In QA → In Acceptance · QA pass, volle Suite 3003
- 2026-12-31 17:35 · In Acceptance → Done
