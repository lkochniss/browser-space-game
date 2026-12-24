---
title: "Erreichbarkeit und Sackgassen ab echtem Start"
date: 2026-12-24
description: "Automatisch prüfen, dass vom Start ohne Demo-Guthaben jedes Gebäude, Schiff und jede Forschung erreichbar ist und kein Zustand ohne Ausweg entsteht"
---

# 219 — Erreichbarkeit und Sackgassen ab echtem Start

## Type, Epic, Domain

- **Type**: TechDebt
- **Epic**: Game Integrity
- **Domain**: Demo
- **Blocked By**: 222, 198
- **Dev Model**: opus

## Summary

Automatisch prüfen, dass vom Start ohne Demo-Guthaben jedes Gebäude, Schiff und jede Forschung erreichbar ist und kein Zustand ohne Ausweg entsteht.

## Context

Der echte Start ist unspielbar (B1). Siehe [Architektur-Review](../../development/architecture-review-2026-12-24.md), Punkt 6.

## Decisions

### 2026-12-24 · Keine Sackgassen

Ein Spieler kann sich nie dauerhaft festfahren, es gibt immer einen Ausweg (Abreißen, Verwerfen). Wird automatisch getestet. Verworfen: Festfahren mit Warnung oder ohne. (User)

### 2026-12-24 · Aufgeteilt

Einzelprobleme stehen in 259 (Warnung), 260 (Siedler), 261 (Abriss), 262 (Expansion), 257 (Lager), 255 (Vorkommen), 214 (Ausbau des einzigen Versorgers). Dieses Ticket ist nur noch die automatische Prüfung. (PO)

## Open Questions

None

## Acceptance Criteria

- [ ] Ein Test belegt: vom Start ohne Demo-Guthaben ist jedes Gebäude, Schiff und jede Forschung erreichbar
- [ ] Ein Test belegt: kein Zustand der Heimat ist ohne Ausweg (leeres Lager, 0 Einwohner, volle Bauplätze)
- [ ] Jede Ausnahme steht mit Begründung in einer Liste im Test
- [ ] Volle Testsuite grün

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
- 2026-12-24 10:58 · Draft → Blocked
- 2026-12-24 12:15 · Blocked → Draft · blockers done, but grown too large: split with user
