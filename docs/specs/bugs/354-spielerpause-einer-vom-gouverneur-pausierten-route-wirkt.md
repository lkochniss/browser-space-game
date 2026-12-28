---
title: "Spielerpause einer vom Gouverneur pausierten Route wirkt nicht"
date: 2026-12-28
description: "TradeRoute::pause ignoriert den zweiten Grund; der Gouverneur setzt die Route fort, obwohl der Spieler sie pausiert hat."
---

# 354 — Spielerpause einer vom Gouverneur pausierten Route wirkt nicht

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: Trade
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Pausiert der Spieler eine Route, die der Gouverneur selbst pausiert hat, bleibt der Grund "Gouverneur" und er setzt sie bei Erholung fort.

## Repro Steps

1. Gouverneur pausiert seine Route wegen Mangel.
2. Spieler pausiert sie.
3. Nächster Tick mit erholtem Vorrat: Route läuft.

## Expected vs Actual

Erwartet: bleibt pausiert. Tatsächlich: läuft wieder.

## Root Cause

`TradeRoute::pause()` tut auf pausierten Routen nichts. Ein fertiger Fix liegt auf wip/349.

## Decisions

### 2026-12-28 · Spielerpause gewinnt
(PO) Die Pause des Spielers ersetzt den Grund; die Handelsseite bietet "Pausieren" auch bei Gouverneurspause.

### Dev-Modell
sonnet.

## Open Questions

None

## Acceptance Criteria

- [x] Zuerst ein Test, der ohne die Änderung fehlschlägt.
- [x] Nach der Spielerpause setzt der Gouverneur die Route nicht fort (Test).
- [x] Die Handelsseite bietet bei Gouverneurspause "Pausieren" an (Test).
- [x] Volle Suite grün; Referenz beschreibt den Stand.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Lieferaufgaben | 349 |

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

`GovernedColonies`.

## Status

`Done`

## Learnings

- 2026-12-28 · dev · fit · easy: portierter Fix

## Progress Log

- 2026-12-28 01:34 · created as Draft
- 2026-12-28 01:34 · Draft → Ready · clear bug from 348 QA
- 2026-12-28 01:34 · base cda08f7, branch wip/354, zusammen mit 345
- 2026-12-28 01:34 · Ready → In Progress
- 2026-12-28 01:48 · In Progress → In QA
- 2026-12-28 01:52 · In QA → In Acceptance · QA pass
- 2026-12-28 01:52 · In Acceptance → Done
