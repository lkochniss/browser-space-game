---
title: "Kriegsschiff-Forschungen heißen englisch"
date: 2027-01-02
description: "Forschungen wie Carrier Mk II heißen englisch, die Schiffe deutsch (Träger Mk II); Namen und Beschreibungen werden deutsch."
---

# 411 — Kriegsschiff-Forschungen heißen englisch

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: Research
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Die zehn Forschungen für Kriegsschiff-Stufen heißen englisch, die Schiffe deutsch. Namen und Beschreibungen werden deutsch.

## Context

`ResearchTree` baut den Namen aus dem Familien-Kürzel ("Carrier Mk II"), `ShipClass::getLabel()` sagt "Träger Mk II". Seit
398 steht beides im selben Sperrgrund nebeneinander. [Research](../../development/reference/research.md).

## Decisions

### Namen wie die Schiffe (2027-01-02, PO)

Die Forschung heißt wie die Klasse, die sie freischaltet. Die Kürzel (Slugs) bleiben, damit Spielstände unverändert
laden. Der User hat das Ticket ohne weitere Absprache auf Ready verlangt.

### Dev-Modell

sonnet: eine Stelle plus erwartete Texte in Tests.

### Dev-Hinweise

- `RefusalTextTest` erwartet den englischen Namen wörtlich.

## Open Questions

Keine

## Acceptance Criteria

- [ ] Jede Forschung `<familie>_mk2` und `_mk3` heißt wie `ShipClass::getLabel()` der Klasse, die sie freischaltet; auch die Beschreibung nennt diesen Namen (Test)
- [ ] Sperrgründe in Konsole und Web nennen den deutschen Forschungsnamen (Test)
- [ ] Die Slugs sind unverändert, erforschte Stufen bleiben erhalten (Test)
- [ ] `research.md` und die Wiki verwenden dieselben Namen (Code-Durchsicht)

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Andere Bezeichnungen wie "Tier-2-Bergbau" | nicht Teil des Befunds |

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/Research`, `tests/GameState`, `tests/Controller` | Kriterien oben |

## Fixtures Needed

None

## Status

`Ready`

## Progress Log

- 2027-01-02 12:38 · created as Draft
- 2027-01-02 12:38 · Draft → Ready · user: no refinement needed
