---
title: "Piratenplaneten als feste Ziele"
date: 2026-12-31
description: "NPC-besetzte Planeten, vor allem in Aussenclustern, die man mit Kampfflotten erobert."
---

# 374 — Piratenplaneten als feste Ziele

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Von Piraten besetzte Planeten in Außenclustern, die man angreift, plündert und danach mit einem Kolonieschiff übernimmt.

## Context

[Combat](../../development/reference/combat.md), [Planets](../../development/reference/planets.md), Piratennester aus 074.

## Decisions

### Eroberung (2027-01-01, User)

Der Angriff bringt nur Beute. Danach lässt sich der Planet mit einem Kolonieschiff übernehmen. Die Piraten tauchen dann
auf einem anderen verlassenen Planeten wieder auf. Verworfen: Planet gehört direkt nach dem Sieg; nur Beute.

### Einzelregeln (2027-01-01, PO)

- Je Außencluster-System ein besetzter Planet, Werte wie das starke Nest, doppelte Beute.
- Nach dem Sieg ist der Planet 3 bis 5 Tage frei. Kolonisiert ihn niemand, kehren die Piraten dorthin zurück.
- Wird er kolonisiert, besetzen sie nach 3 bis 5 Tagen einen anderen unbesiedelten Planeten im selben Cluster. Gibt es
  keinen, keinen.
- Besetzte Planeten lassen sich nicht kolonisieren.

### Dev-Modell

opus: neuer Zustand am Planeten, Kampf, Kolonisation und Rückkehr.

## Open Questions

Keine

## Acceptance Criteria

- [ ] Jedes Außencluster-System hat einen besetzten Planeten, auch in vorhandenen Spielständen (Test)
- [ ] Ein besetzter Planet lässt sich nicht kolonisieren, der Grund wird genannt (Test)
- [ ] Ein Sieg gibt die Beute als Feld; danach ist die Kolonisation möglich (Test)
- [ ] Ohne Kolonisation sind die Piraten nach 3 bis 5 Tagen zurück, mit Kolonisation auf einem anderen unbesiedelten Planeten (Test)
- [ ] Konsole und Web zeigen Besetzung, Angriff und Rückkehr (Test)
- [ ] `combat.md`, `planets.md` und die Wiki beschreiben es (Code-Durchsicht)

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/Battle`, `tests/Planet` | Kriterien oben |

## Fixtures Needed

Außencluster mit freiem und besetztem Planeten.

## Status

`In Progress`

## Progress Log

- 2026-12-31 07:23 · created as Draft
- 2026-12-31 16:28 · aus 244: Flottenbegegnung, Verstecken im Nebel und Hinterhalt gehoeren ins NPC-Paket (374/074)
- 2027-01-01 14:09 · Draft → Ready · user decided 2027-01-01
- 2027-01-02 12:26 · base 7cfb42a
- 2027-01-02 12:26 · Ready → In Progress · delivery started
