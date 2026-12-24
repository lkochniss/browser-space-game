---
title: "Fördertechnik beschleunigt auch Schmelzen und Raffinerien"
date: 2026-12-24
description: "Der Start wartet auf Eisenbarren; die Fördertechnik hilft nur den Minen."
---

# 302 — Fördertechnik beschleunigt auch Schmelzen und Raffinerien

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Der Start wartet auf Eisenbarren; die Fördertechnik hilft nur den Minen.

## Context

Befunde: `docs/development/playthroughs.md`, vierter Lauf und Vergleich.

## Decisions

### 2026-12-24 · Festlegung

Durchsatz statt Ausbeute: mehr Barren kosten entsprechend mehr Erz und Kohle. (User: Fördertechnik wirkt auch auf die Schmelze)

## Open Questions

Keine

## Acceptance Criteria

- [x] Fördertechnik erhöht den Durchsatz aller Schmelzen und Raffinerien nach derselben Kurve wie die Minen, der Eingang wächst im Rezeptverhältnis mit; Stufe 1 = plus 40 % (Test)
- [x] Reicht der Eingang nicht, wird nur so viel verarbeitet wie möglich, nichts wird aus dem Nichts erzeugt (Test)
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

- 2026-12-24 · dev · pitfall · Die meisten Rezepte liefern 1 je Stufe: floor(x1,4) wirkt nicht; Bruchteil über die Tick-Nummer verteilen.

## Progress Log

- 2026-12-24 21:05 · created as Draft
- 2026-12-24 21:05 · Draft → Ready · user agreed 2026-12-24
- 2026-12-24 21:05 · base 19fb008
- 2026-12-24 21:05 · Ready → In Progress · delivery started
- 2026-12-24 21:21 · In Progress → In QA · dev done, 1350 green
- 2026-12-24 21:24 · In QA → In Acceptance
- 2026-12-24 21:24 · In Acceptance → Done
