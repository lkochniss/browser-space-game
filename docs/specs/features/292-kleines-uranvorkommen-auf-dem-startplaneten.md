---
title: "Kleines Uranvorkommen auf dem Startplaneten"
date: 2026-12-24
description: "Der Hyperraum-Antrieb braucht Uran, das es vom Start aus nicht gibt."
---

# 292 — Kleines Uranvorkommen auf dem Startplaneten

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Der Hyperraum-Antrieb braucht Uran, das es vom Start aus nicht gibt.

## Context

Reisen wachsen Schritt für Schritt, Kolonien sind Tankpunkte.

## Decisions

### 2026-12-24 · Startregel

Alles bis zum ersten fremden System kommt vom Startplaneten; seltene Stoffe dürfen erst weiter draußen liegen. (User)

## Open Questions

Keine

## Acceptance Criteria

- [x] Ein neuer Startplanet hat ein kleines Uranvorkommen; bestehende Spielstände bekommen es genau einmal (Test)
- [x] Vom echten Start aus ist ftl_hyperdrive nur mit Vorkommen des Startplaneten erforschbar, inklusive genug Bauplätzen (Test ohne Guthaben von außen)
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

- 2026-12-24 · dev · pitfall · Jedes weitere Schüttgut-Vorkommen senkt die Standard-Lagergrenze aller Erze (getStorageLimitPercent) und kann Ausbauten blockieren.

## Progress Log

- 2026-12-24 18:24 · created as Draft
- 2026-12-24 18:24 · Draft → Ready · user agreed concept 2026-12-24
- 2026-12-24 18:24 · base 7f2b2ad
- 2026-12-24 18:24 · Ready → In Progress · delivery started, lean mode
- 2026-12-24 18:40 · In Progress → In QA · dev done, 1267 green
- 2026-12-24 18:43 · In QA → In Acceptance
- 2026-12-24 18:43 · In Acceptance → Done
