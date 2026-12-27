---
title: "Erschöpfte Welten werden Industriewelten"
date: 2026-12-27
description: "Ein Planet ohne lohnende Vorkommen bekommt als Industriewelt einen Verarbeitungsbonus; Terraforming folgt später."
---

# 340 — Erschöpfte Welten werden Industriewelten

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: Planet
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Ein Planet ohne lohnende Vorkommen bekommt als Industriewelt einen Verarbeitungsbonus. Terraforming folgt später.

## Context

Ein leeres Vorkommen liefert nichts, die Mine belegt weiter Plätze und lässt sich abreißen (336). Kein Typ hat einen Verarbeitungsbonus (`getRefinementBonus` ist überall 0). Terraforming steht nur im Wiki (027 Draft). Ein mittleres Vorkommen hält bei Minenstufe 5 zwei Jahre, ein kleines gut zwei Monate.

## Decisions

### 2026-12-27 · Richtung
Erschöpfte Welten werden Industriewelten mit Verarbeitungsbonus, Terraforming kommt später (User, Vorschlag angenommen).

## Open Questions

- Entscheidet der Spieler über die Umwandlung, oder folgt sie aus der Erschöpfung? Ab wann ist sie erlaubt, was kostet sie?
- Höhe des Bonus und was mit Minen und Restvorkommen geschieht.
- Sollen Vorkommen früher ausgehen als heute?

## Acceptance Criteria

- [ ] Ein Planet, der die Bedingung erfüllt, lässt sich im Web als Industriewelt führen und verarbeitet mit Bonus (Test).
- [ ] Ein Spiellauf zeigt Erschöpfung und Umwandlung.
- [ ] Spielerwiki und Referenz beschreiben den Stand.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Terraforming | später, 027 |
| Typvergleich im Spiellauf | 277 |

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

Offen bis zum Refinement

## Progress Log

- 2026-12-27 15:56 · created as Draft
