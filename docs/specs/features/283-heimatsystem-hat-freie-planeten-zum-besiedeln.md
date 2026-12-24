---
title: "Heimatsystem hat freie Planeten zum Besiedeln"
date: 2026-12-24
description: "Das Heimatsystem besteht nur aus dem Startplaneten."
---

# 283 — Heimatsystem hat freie Planeten zum Besiedeln

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Das Heimatsystem besteht nur aus dem Startplaneten.

## Context

Befunde: `docs/development/playthroughs.md`.

## Decisions

### 2026-12-24 · Festlegung

3 freie Planeten, mindestens 2 mit Eisen. (PO, aus Spielläufen)

## Open Questions

Keine

## Acceptance Criteria

- [x] Jedes Heimatsystem hat 3 freie Planeten, mindestens 2 davon mit Eisen; auch bestehende Spielstände (Test)
- [x] Vom echten Start lässt sich eine Kolonie im Heimatsystem gründen (Test)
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

- 2026-12-24 · dev · pitfall · Mehr Planeten brechen feste Zählungen; findOneBy(['player' => null]) trifft zufällige Typen.

## Progress Log

- 2026-12-24 17:58 · created as Draft
- 2026-12-24 17:58 · Draft → Ready · from playthroughs
- 2026-12-24 18:04 · Ready → In Progress
- 2026-12-24 18:04 · In Progress → In QA · dev done, 1224 green
- 2026-12-24 18:06 · In QA → In Acceptance
- 2026-12-24 18:06 · In Acceptance → Done
