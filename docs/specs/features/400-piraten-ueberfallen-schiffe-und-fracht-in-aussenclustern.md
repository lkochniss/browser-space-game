---
title: "Piraten überfallen Schiffe und Fracht in Außenclustern"
date: 2027-01-01
description: "Piraten greifen in Außenclustern mit Vorwarnung Schiffe und Fracht an, keine Kolonien."
---

# 400 — Piraten überfallen Schiffe und Fracht in Außenclustern

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: Faction
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Piraten greifen in Außenclustern mit Vorwarnung Schiffe und Fracht an, keine Kolonien.

## Context

[Combat](../../development/reference/combat.md), 074. NPCs greifen nur in Außenclustern von sich aus an (User 2026-12-31).

## Decisions

### Härte (2027-01-01, User)

Piraten treffen nur Schiffe und Fracht, mit Vorwarnung. Später gibt es NPC-Fraktionen, die plündern dürfen. Verworfen
für Piraten: Kolonien plündern oder erobern.

### Einzelregeln (2027-01-01, PO)

- Ziel sind Flotten und Transporter, die in einem Außencluster liegen oder dorthin fliegen. Startcluster sind sicher.
- Vorwarnung 2 Stunden Spielzeit; wer bis dahin fort ist, wird nicht angegriffen.
- Höchstens ein Überfall je Außencluster-System in 24 Stunden.
- Verliert der Spieler, gehen zerstörte Schiffe samt Fracht verloren; überlebende Transporter verlieren die halbe Fracht.

### Dev-Modell

opus: zeitgesteuerte Angriffe im Welt-Tick.

## Open Questions

Keine

## Acceptance Criteria

- [ ] Ein Überfall wird 2 Stunden vorher in Konsole und Web gemeldet; abgezogene Schiffe bleiben unbehelligt (Test)
- [ ] Nur Außencluster, höchstens einer je System in 24 Stunden, nie Kolonien (Test)
- [ ] Bei Niederlage gelten die Verluste wie unter "Einzelregeln", mit Bericht (Test)
- [ ] Ein langer Zeitsprung und viele kurze ergeben denselben Stand (Test)
- [ ] `combat.md` und die Wiki beschreiben die Überfälle (Code-Durchsicht)

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/Battle`, `tests/Tick` | Kriterien oben |

## Fixtures Needed

Flotte und Transporter im Außencluster; feste Zufallsquelle.

## Status

`Ready`

## Progress Log

- 2027-01-01 14:09 · created as Draft
- 2027-01-01 14:09 · Draft → Ready · user decided 2027-01-01
