---
title: "Ausbau als Auftrag mit Ziel-Level"
date: 2026-12-24
description: "Während des Ausbaus arbeitet das alte Level weiter, Abbruch stellt den alten Zustand her"
---

# 214 — Ausbau als Auftrag mit Ziel-Level

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: Building System
- **Domain**: Building
- **Blocked By**: 210
- **Dev Model**: opus

## Summary

Während des Ausbaus arbeitet das alte Level weiter, Abbruch stellt den alten Zustand her.

## Context

Heute wird das Level sofort erhöht und das Gebäude ist bis zur Fertigstellung wirkungslos (T-062). Daraus folgt Exploit E1. Siehe [Architektur-Review](../../development/architecture-review-2026-12-24.md), Punkt 4. Vor dem Refinement mit T-173 (Ready, HQ deckelt Gebäude-Level) abstimmen, beide ändern den Ausbau.

## Decisions

### 2026-12-24 · Altes Level arbeitet weiter

Während des Ausbaus arbeitet das Gebäude auf der alten Stufe weiter. Ändert T-062. Verworfen: Stillstand beim Ausbau. (User)

## Open Questions

Keine.

## Acceptance Criteria

- [ ] Während eines Ausbaus produziert das Gebäude mit dem alten Level (Test)
- [ ] Nach Fälligkeit gilt das Ziel-Level (Test)
- [ ] Abbruch belässt das alte Level und erstattet anteilig (Test)
- [ ] Abbruch eines Ausbaus kann nie ein höheres Level oder sofortige Fertigstellung ergeben (Test)
- [ ] Wiki-Notiz unter `docs/wiki/` und technische Referenzseite beschreiben das geänderte Verhalten
- [ ] Auch Strom, Verteidigung und Freischaltungen (Werft, Labor, Teleskop, Akademie) wirken während eines Ausbaus auf alter Stufe weiter (Test)
- [ ] Ein Ausbau des einzigen Versorgungsgebäudes unterbricht die Versorgung nicht (Test)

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
