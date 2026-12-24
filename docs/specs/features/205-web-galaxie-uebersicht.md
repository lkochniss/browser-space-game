---
title: "Web: Galaxie-Übersicht"
date: 2026-12-24
description: "Liste der entdeckten Systeme mit Planeten und POIs"
---

# 205 — Web: Galaxie-Übersicht

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: Web Demo
- **Domain**: SolarSystem
- **Blocked By**: 200
- **Dev Model**: sonnet

## Summary

Liste der entdeckten Systeme mit Planeten und POIs.

## Context

Konsolen-Menü: Galaxy Overview. Verhalten siehe [discovery.md](../../development/reference/discovery.md), Regeln siehe [Frontend-Guideline](../../development/frontend-guideline.md). Die grafische Karte ist T-160 und nicht Teil davon.

## Decisions

Noch keine, wird im Refinement entschieden.

## Open Questions

None

## Acceptance Criteria

- [ ] Jede Aktion aus "Galaxy Overview" ist im Browser ausführbar und nutzt denselben Command oder Service wie die Konsole (Test je Aktion)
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
