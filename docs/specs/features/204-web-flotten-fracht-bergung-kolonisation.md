---
title: "Web: Flotten, Fracht, Bergung, Kolonisation"
date: 2026-12-24
description: "Flotten bilden und bewegen, laden und entladen, Salvage starten und stoppen, Planet kolonisieren"
---

# 204 — Web: Flotten, Fracht, Bergung, Kolonisation

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: Web Demo
- **Domain**: Fleet
- **Blocked By**: 200
- **Dev Model**: sonnet

## Summary

Flotten bilden und bewegen, laden und entladen, Salvage starten und stoppen, Planet kolonisieren.

## Context

Konsolen-Menü: Create/Move/Disband Fleet, Load/Unload Cargo, Start/Stop Salvage, Colonize Planet. Verhalten siehe [fleets.md](../../development/reference/fleets.md), Regeln siehe [Frontend-Guideline](../../development/frontend-guideline.md).

## Decisions

Noch keine, wird im Refinement entschieden.

## Open Questions

None

## Acceptance Criteria

- [ ] Jede Aktion aus "Create/Move/Disband Fleet, Load/Unload Cargo, Start/Stop Salvage, Colonize Planet" ist im Browser ausführbar und nutzt denselben Command oder Service wie die Konsole (Test je Aktion)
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
