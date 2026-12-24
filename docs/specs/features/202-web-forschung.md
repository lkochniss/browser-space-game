---
title: "Web: Forschung"
date: 2026-12-24
description: "Forschungsbaum mit Stand, Kosten, Voraussetzungen; Forschung starten inklusive Booster-Labs"
---

# 202 — Web: Forschung

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: Web Demo
- **Domain**: Research
- **Blocked By**: 200
- **Dev Model**: sonnet

## Summary

Forschungsbaum mit Stand, Kosten, Voraussetzungen; Forschung starten inklusive Booster-Labs.

## Context

Konsolen-Menü: Forschung. Verhalten siehe [research.md](../../development/reference/research.md), Regeln siehe [Frontend-Guideline](../../development/frontend-guideline.md).

## Decisions

Noch keine, wird im Refinement entschieden.

## Open Questions

None

## Acceptance Criteria

- [ ] Jede Aktion aus "Forschung" ist im Browser ausführbar und nutzt denselben Command oder Service wie die Konsole (Test je Aktion)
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
