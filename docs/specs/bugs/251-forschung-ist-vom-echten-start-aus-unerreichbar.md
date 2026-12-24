---
title: "Forschung ist vom echten Start aus unerreichbar"
date: 2026-12-24
description: "Das Forschungslabor braucht Silizium und Kupfer, deren Minen erst durch Forschung freigeschaltet werden."
---

# 251 — Forschung ist vom echten Start aus unerreichbar

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Ohne Demo-Guthaben kann man nie forschen: `RESEARCH_LAB` kostet Eisen, Silizium und Kupfer, die Minen für Silizium und Kupfer brauchen Forschung.

## Repro Steps

1. Startplanet ohne Demo-Buff claimen.
2. Forschungslabor bauen: Silizium und Kupfer fehlen und sind nicht beschaffbar.

## Expected vs Actual

Erwartet: Forschung ist vom Start aus erreichbar. Tatsächlich: unerreichbar.

## Root Cause

Kosten des Labors gegen die Freischaltung der Minen (`basic_mining`, `advanced_mining`).

## Decisions

### 2026-12-24 · Labor nur aus Eisen

Das erste Forschungslabor kostet nur Eisen. Verworfen: Startvorrat an Kupfer und Silizium; Minen ohne Forschung. (User)

## Open Questions

None

## Acceptance Criteria

- [x] Stufe 1 des Forschungslabors kostet ausschließlich Eisen (Test)
- [x] Vom Start ohne Demo-Guthaben aus lässt sich mit Spielaktionen und Ticks das Labor bauen und `basic_mining` erforschen (Test, schlägt ohne Fix fehl)
- [x] Wiki-Notiz unter `docs/wiki/` und technische Referenzseite beschreiben die Kosten

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

Frischer Claim ohne Demo-Buff.

## Status

`Done`

## Learnings

- 2026-12-24 · dev · pitfall · BuildingCostConfig skaliert eine Basis für alle Stufen: L1 ändern ändert jeden Ausbau ($upgradeCosts); Reparatur folgt L1.
- 2026-12-24 · dev · fit · right: Ausbaukosten getrennt
- 2026-12-24 · tester · pitfall · Die Bauschlange (3 Plätze) wird vor den Rohstoffen geprüft: vor einer Ablehnung wegen Rohstoffen erst ticken.
- 2026-12-24 · tester · fit · right: Queue, Forschungs- und Reparaturkosten
- 2026-12-24 · qa · fit · right: Upgrade, Erstattung, Reparatur

## Progress Log

- 2026-12-24 11:22 · created as Draft
- 2026-12-24 11:22 · Draft → Ready · user: lab costs only iron
- 2026-12-24 11:24 · base 9cb57a0
- 2026-12-24 11:24 · Ready → In Progress · delivery started (dev done in worktree)
- 2026-12-24 11:27 · In Progress → In QA
- 2026-12-24 11:28 · In QA → In Acceptance · QA pass: 826 tests
- 2026-12-24 11:28 · In Acceptance → Done
