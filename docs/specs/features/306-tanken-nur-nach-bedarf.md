---
title: "Tanken nur nach Bedarf"
date: 2026-12-24
description: "Schiffe tanken immer voll, mit großen Antrieben leert ein kurzer Flug den Planeten."
---

# 306 — Tanken nur nach Bedarf

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Schiffe tanken immer voll, mit großen Antrieben leert ein kurzer Flug den Planeten.

## Context

Befunde: `docs/development/playthroughs.md`, vierter Lauf und Vergleich.

## Decisions

### 2026-12-24 · Festlegung

Nur Bedarf statt randvoll. (User)

## Open Questions

Keine

## Acceptance Criteria

- [x] Beim Abflug wird nur getankt, was der Flug samt Rückweg-Reserve braucht; was schon im Tank ist, zählt (Test)
- [x] Kein bisher möglicher Flug wird dadurch unmöglich, und kein Schiff kann stranden (Tests aus 287 bleiben gültig oder werden begründet angepasst)
- [x] Bergung tankt genug für eine sinnvolle Bergungsdauer: bis zu 48 Ticks plus Rückweg (Test)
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

- 2026-12-24 · dev · fit · hard: fünf verzahnte Tickets mit Spielstand-Upgrades

## Progress Log

- 2026-12-24 21:05 · created as Draft
- 2026-12-24 21:05 · Draft → Ready · user agreed 2026-12-24
- 2026-12-24 21:05 · base 19fb008
- 2026-12-24 21:05 · Ready → In Progress · delivery started
- 2026-12-24 21:21 · In Progress → In QA · dev done, 1350 green
- 2026-12-24 21:24 · In QA → In Acceptance
- 2026-12-24 21:24 · In Acceptance → Done
