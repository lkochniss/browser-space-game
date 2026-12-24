---
title: "Start mit Wasser für einen Tag"
date: 2026-12-24
description: "Wer alle 8 Stunden spielt, hat ab Tick 29 kein Wasser."
---

# 305 — Start mit Wasser für einen Tag

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Wer alle 8 Stunden spielt, hat ab Tick 29 kein Wasser.

## Context

Befunde: `docs/development/playthroughs.md`, vierter Lauf und Vergleich.

## Decisions

### 2026-12-24 · Festlegung

Vorrat für 96 Ticks. (User)

## Open Questions

Keine

## Acceptance Criteria

- [ ] Ein neuer Start ohne jede Aktion hat 96 Ticks lang keinen Mangel an Wasser oder Nahrung (Test)
- [ ] Die Lagergrenzen am Start fassen den Vorrat
- [ ] Wiki-Notiz und technische Referenzseite beschreiben das Verhalten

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

`In QA`

## Progress Log

- 2026-12-24 21:05 · created as Draft
- 2026-12-24 21:05 · Draft → Ready · user agreed 2026-12-24
- 2026-12-24 21:05 · base 19fb008
- 2026-12-24 21:05 · Ready → In Progress · delivery started
- 2026-12-24 21:21 · In Progress → In QA · dev done, 1350 green
