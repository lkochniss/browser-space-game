---
title: "Forschungs-Warteschlange"
date: 2026-12-24
description: "Nur eine Forschung läuft, wer selten spielt, verliert Zeit."
---

# 303 — Forschungs-Warteschlange

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Nur eine Forschung läuft, wer selten spielt, verliert Zeit.

## Context

Befunde: `docs/development/playthroughs.md`, vierter Lauf und Vergleich.

## Decisions

### 2026-12-24 · Festlegung

3 Warteplätze. (User)

## Open Questions

Keine

## Acceptance Criteria

- [x] Neben der laufenden Forschung lassen sich 3 weitere vormerken; sie starten der Reihe nach, sobald die vorige fertig ist, auch während eines Zeitsprungs zum richtigen Tick (Test)
- [x] Kosten werden erst beim Start abgezogen; reicht der Bestand oder eine Voraussetzung nicht, wartet der erste Eintrag und die Konsole nennt den Grund (Test)
- [x] Einträge lassen sich entfernen, ohne Kosten (Test)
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

## Progress Log

- 2026-12-24 21:05 · created as Draft
- 2026-12-24 21:05 · Draft → Ready · user agreed 2026-12-24
- 2026-12-24 21:05 · base 19fb008
- 2026-12-24 21:05 · Ready → In Progress · delivery started
- 2026-12-24 21:21 · In Progress → In QA · dev done, 1350 green
- 2026-12-24 21:24 · In QA → In Acceptance
- 2026-12-24 21:24 · In Acceptance → Done
