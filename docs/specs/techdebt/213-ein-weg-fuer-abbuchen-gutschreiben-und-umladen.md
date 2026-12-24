---
title: "Ein Weg für Abbuchen, Gutschreiben und Umladen"
date: 2026-12-24
description: "Alle Bestandsänderungen (Rohstoffe und Bevölkerung) laufen über eine Stelle: nie negativ, Lager-Obergrenze, Heimatplanet der gebundenen Bevölkerung"
---

# 213 — Ein Weg für Abbuchen, Gutschreiben und Umladen

## Type, Epic, Domain

- **Type**: TechDebt
- **Epic**: Architecture
- **Domain**: Resource
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Alle Bestandsänderungen (Rohstoffe und Bevölkerung) laufen über eine Stelle: nie negativ, Lager-Obergrenze, Heimatplanet der gebundenen Bevölkerung.

## Context

Jeder Service rechnet selbst. Daraus folgen E2, E6 und B4. Siehe [Architektur-Review](../../development/architecture-review-2026-12-24.md), Punkt 3.

## Decisions

Noch keine, wird im Refinement entschieden.

## Open Questions

- Was passiert mit Überschuss, wenn das Lager voll ist (Erstattung, Recycling)? Empfehlung: verfällt, mit Hinweis.

## Acceptance Criteria

- [ ] Keine Buchung ergibt einen negativen Bestand (Test)
- [ ] Keine Gutschrift überschreitet das Lagervolumen; der Überschuss folgt einer festgelegten Regel (Test)
- [ ] Gebundene Bevölkerung kennt ihren Heimatplaneten und wird dort freigegeben (Test)
- [ ] Ein Test verbietet direkte Bestandsänderungen außerhalb dieser Stelle

## Manual Verification

None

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
