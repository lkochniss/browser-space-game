---
title: "Web: Crew und Herkunft"
date: 2026-12-24
description: "Captain ausbilden, zuweisen, boosten; Spieler-Herkunft einmalig wählen"
---

# 206 — Web: Crew und Herkunft

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: Web Demo
- **Domain**: Ship
- **Blocked By**: 200
- **Dev Model**: sonnet

## Summary

Captain ausbilden, zuweisen, boosten; Spieler-Herkunft einmalig wählen.

## Context

Konsolen-Menü: Crew: Train/Assign/Boost, Set Background. Verhalten siehe [crew.md](../../development/reference/crew.md), Regeln siehe [Frontend-Guideline](../../development/frontend-guideline.md).

## Decisions

Noch keine, wird im Refinement entschieden.

## Open Questions

None

## Acceptance Criteria

- [ ] Jede Aktion aus "Crew: Train/Assign/Boost, Set Background" ist im Browser ausführbar und nutzt denselben Command oder Service wie die Konsole (Test je Aktion)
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
