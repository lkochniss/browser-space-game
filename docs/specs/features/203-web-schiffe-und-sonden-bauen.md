---
title: "Web: Schiffe und Sonden bauen"
date: 2026-12-24
description: "Schiffs- und Sondenbau mit Voraussetzungen, Liste der Schiffe mit Fracht"
---

# 203 — Web: Schiffe und Sonden bauen

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: Web Demo
- **Domain**: Ship
- **Blocked By**: 200
- **Dev Model**: sonnet

## Summary

Schiffs- und Sondenbau mit Voraussetzungen, Liste der Schiffe mit Fracht.

## Context

Konsolen-Menü: Build Ship, Build Probe. Verhalten siehe [ships.md](../../development/reference/ships.md), Regeln siehe [Frontend-Guideline](../../development/frontend-guideline.md).

## Decisions

Noch keine, wird im Refinement entschieden.

## Open Questions

None

## Acceptance Criteria

- [ ] Jede Aktion aus "Build Ship, Build Probe" ist im Browser ausführbar und nutzt denselben Command oder Service wie die Konsole (Test je Aktion)
- [ ] Voraussetzungen und Sperrgründe stehen als Text am Element
- [ ] Ablehnungen erscheinen als Meldung, der Zustand bleibt unverändert (Test je Exception-Typ)
- [ ] [manual] Durchlauf im Browser

## Manual Verification

Die `[manual]`-ACs.

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|
| PHPUnit je AC | siehe ACs |

## Fixtures Needed

Werden im Refinement festgelegt.

## Status

`Draft`

## Progress Log

- 2026-12-24 09:30 · created as Draft
