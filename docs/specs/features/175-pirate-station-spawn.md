---
title: "175 — Pirate-Owned-Station-Spawn (Galaxy-Bootstrap)"
date: 2026-12-24
description: "Galaxy-Bootstrap-Spawn von Pirate-owned + ABANDONED Stations (Lost-Tech-Lore)"
---

# 175 — Piratenstationen angreifen und übernehmen

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: NPC Factions
- **Domain**: POI
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Piratenstationen in Außenclustern, die man angreift, plündert und danach mit einem Kolonieschiff übernimmt.

## Context

[POI](../../development/reference/poi.md), [Combat](../../development/reference/combat.md), Muster 374. Enthält 176.

## Decisions

### Wie Planeten (2027-01-01, User)

Der Angriff bringt nur Beute, danach Übernahme mit einem Kolonieschiff, die Piraten weichen an einen anderen verlassenen
Ort aus. Verworfen: Besitz direkt nach dem Sieg.

### Einzelregeln (2027-01-01, PO)

Eine Piratenstation je Außencluster, Werte und Beute wie das starke Nest. Nach dem Sieg 3 bis 5 Tage frei, wie in 374.
Das Kolonieschiff wird bei der Übernahme verbraucht. Die Funktionen der Station stehen in 402.

## Open Questions

Keine

## Acceptance Criteria

- [ ] Je Außencluster eine Piratenstation, auch in vorhandenen Spielständen (Test)
- [ ] Ein Sieg gibt Beute; danach lässt sie sich mit einem Kolonieschiff übernehmen, vorher nicht (Test)
- [ ] Ohne Übernahme sind die Piraten nach 3 bis 5 Tagen zurück, mit Übernahme an einem anderen verlassenen Ort (Test)
- [ ] Konsole und Web zeigen Station, Angriff und Übernahme (Test)
- [ ] `poi.md`, `combat.md` und die Wiki beschreiben es (Code-Durchsicht)

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Funktionen der Station | 402 |
| Handel | 403 |

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/Battle`, `tests/POI` | Kriterien oben |

## Fixtures Needed

Außencluster mit Piratenstation und Kolonieschiff.

## Status

`Ready`

## Progress Log

- 2027-01-01 14:11 · Draft → Ready · user decided 2027-01-01
