---
title: "Alle Kriegsschiffklassen baubar"
date: 2027-01-01
description: "Zerstörer, Kreuzer, Schlachtschiff und Träger lassen sich samt Mk II und III in Konsole und Web bauen."
---

# 398 — Alle Kriegsschiffklassen baubar

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: Ship
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Zerstörer, Kreuzer, Schlachtschiff und Träger lassen sich samt Mk II und III in Konsole und Web bauen.

## Context

Nur die Fregatte Mk I ist freigegeben (`ShipClass::OFFERED`). Werte, Kosten und Werftstufen stehen schon in [Ships](../../development/reference/ships.md). Damit bekommen 10 Forschungen einen Nutzen (aus 362).

## Decisions

### Alle Klassen (2027-01-01, User)

Alle Kampfschiffklassen werden baubar. Verworfen: nur Fregatten; Forschungen ausblenden.

### Werte (2027-01-01, PO)

Vorhandene Werte, Kosten, Werftstufen und Voraussetzungen bleiben. Balancing erst nach Testspielen.

## Open Questions

Keine

## Acceptance Criteria

- [ ] Jede Klasse und Mk-Stufe lässt sich in Konsole und Web bauen, sobald Werftstufe, Forschung, Captain und Kosten erfüllt sind (Test)
- [ ] Vorher steht der fehlende Grund dabei (Test)
- [ ] Jede Klasse ist vom echten Start aus baubar: die Kosten passen in ausbaubare Lagergrenzen (Test)
- [ ] Ein Träger kämpft gegen ein starkes Nest, Verluste und Schrott folgen seiner Klasse (Test)
- [ ] `ships.md`, `research.md` und die Wiki-Seite Raumschiff nennen die baubaren Klassen (Code-Durchsicht)

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/Ship`, `tests/Controller`, `tests/Demo/Command` | Kriterien oben |

## Fixtures Needed

Spielstart mit ausgebauter Werft und Lagern.

## Status

`In Progress`

## Progress Log

- 2027-01-01 14:04 · created as Draft
- 2027-01-01 14:04 · Draft → Ready · user decided 2027-01-01
- 2027-01-02 11:55 · base b5097db
- 2027-01-02 11:55 · Ready → In Progress · delivery started
