---
title: "Galaxie ohne Ozean- oder Eis-/Vulkanwelt"
date: 2026-12-31
description: "Fremde Systeme haben je einen zufaelligen Planeten; Kunstharz oder Tritium koennen als Vorkommen ganz fehlen."
---

# 369 — Galaxie ohne Ozean- oder Eis-/Vulkanwelt

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Jede neue Galaxie bekommt garantiert eine Ozeanwelt und eine Eis- oder Vulkanwelt, sonst sind Kunstharz oder Tritium
unter Umständen nicht als Vorkommen erreichbar.

## Repro Steps

1. Demo mehrfach mit `--reset` neu beginnen.
2. Alle fremden Systeme erkunden.

## Expected vs Actual

Erwartet: in jeder Galaxie gibt es beide Welten. Tatsächlich fehlt oft die Ozeanwelt.

## Root Cause

`generateGalaxy()` würfelt jeden fremden Planetentyp unabhängig.

## Decisions

### 2026-12-31 · Garantie

Jede neue Galaxie hat ausser dem Startplaneten mindestens eine Ozeanwelt und mindestens eine Eis- oder Vulkanwelt.
Verworfen: die Güter nur aus Asteroidenfeldern (Zufall). (User)

### 2026-12-31 · Umsetzung

Zwei verschiedene fremde Systeme bekommen den Typ fest (Ozean; Eis oder Vulkan), welche das sind, ist zufällig. Die
übrigen bleiben zufällig. (PO)

### Dev-Modell

sonnet: eine Stelle in der Erzeugung plus Test.

## Open Questions

None

## Acceptance Criteria

- [x] Test: in 200 neu erzeugten Galaxien hat jede ausser dem Startplaneten mindestens eine Ozeanwelt mit Vorkommen
      `PLASTIC_RESIN` und mindestens eine Eis- oder Vulkanwelt mit Vorkommen `TRITIUM_ORE`.
- [x] Test: über dieselben 200 Galaxien liegt die garantierte Ozeanwelt nicht immer im selben Systemplatz, und die zweite
      garantierte Welt ist mindestens einmal eine Eis- und mindestens einmal eine Vulkanwelt.
- [x] Die Galaxie hat weiterhin 5 Systeme, jedes fremde System genau einen Planeten (Test).
- [x] `docs/development/reference/planets.md` und `docs/wiki/Sonnensystem.md` nennen die Garantie.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Bestehende Spielstände umbauen | Demo lässt sich mit `--reset` neu beginnen |
| Aussencluster | 370 |

## Affected Tests

| Test | What is added |
|------|---------------|
| neu `tests/Planet/Command/GalaxyPlanetGuaranteeTest.php` | Garantie und Streuung |

## Fixtures Needed

None

## Status

`Done`

## Learnings

- 2026-12-31 · dev · pitfall · The wiki has no Kunstharz or Tritium pages; link [[Rohstoff/...]].
- 2026-12-31 · dev · pitfall · Tests claiming many galaxies in one database pick the newest via positionX >= home.positionX.
- 2026-12-31 · dev · fit · right: one place in generation plus test and docs
- 2026-12-31 · qa · gap · reference/player.md (Bootstrap ClaimStartPlanet) also describes galaxy generation.
- 2026-12-31 · qa · fit · right: one method plus test

## Progress Log

- 2026-12-31 07:11 · created as Draft
- 2026-12-31 07:12 · Draft → Ready · Garantie entschieden, ACs messbar
- 2026-12-31 10:41 · base 803253c
- 2026-12-31 10:41 · Ready → In Progress · delivery started
- 2026-12-31 10:51 · dev done with test and docs (no separate tester/doc-writer): GalaxyPlanetGuaranteeTest, 2864 tests green
- 2026-12-31 10:51 · In Progress → In QA
- 2026-12-31 11:01 · In QA → In Acceptance · QA pass: 2864 tests, 43 JS
- 2026-12-31 11:01 · In Acceptance → Done
