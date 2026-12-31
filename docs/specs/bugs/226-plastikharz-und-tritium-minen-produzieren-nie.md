---
title: "Plastikharz- und Tritium-Minen produzieren nie"
date: 2026-12-24
description: "Kein Planetentyp hat diese Deposits; beide Rohstoffe gibt es nur aus zufälligen Asteroiden"
---

# 226 — Plastikharz- und Tritium-Minen produzieren nie

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: Game Integrity
- **Domain**: Resource
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Kein Planetentyp hat diese Deposits; beide Rohstoffe gibt es nur aus zufälligen Asteroiden.

## Context

Aus `PlanetType` und `ClaimStartPlanetCommandService` abgelesen. Folge: Composite, Hull-Plate und Shield-Module können in einer Galaxie unerreichbar sein. Quelle: [Architektur-Review](../../development/architecture-review-2026-12-24.md).

## Decisions

Noch keine, wird im Refinement entschieden.

## Open Questions

- Woher kommen Harz und Tritium? Empfehlung: Deposits auf OCEAN bzw. ICE/GAS_GIANT.

## Acceptance Criteria

- [ ] Zuerst ein Regressionstest, der ohne Fix fehlschlägt: es gibt keinen Planetentyp mit Deposit für `PLASTIC_RESIN` und `TRITIUM_ORE`
- [ ] Beide Rohstoffe sind in jeder erzeugten Welt erreichbar (Test)
- [ ] Volle Testsuite grün
- [ ] Wiki-Notiz unter `docs/wiki/` und technische Referenzseite beschreiben das geänderte Verhalten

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

`Won't Fix`

## Progress Log

- 2026-12-24 09:30 · created as Draft
- 2026-12-31 21:53 · Draft → Won't Fix · bereits erledigt durch T-339/T-369 (GalaxyPlanetGuaranteeTest)
