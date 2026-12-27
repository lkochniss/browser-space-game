---
title: "Erweiterte Vorkommen je Planetentyp, kleine Mengen auf erdähnlichen Welten"
date: 2026-12-27
description: "Kunstharz und Tritium bekommen Vorkommen; erdähnliche Planeten haben von den erweiterten Rohstoffen kleine Mengen."
---

# 339 — Erweiterte Vorkommen je Planetentyp, kleine Mengen auf erdähnlichen Welten

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: Resource
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Kunstharz und Tritium bekommen Vorkommen. Erdähnliche Planeten haben mehr der erweiterten Rohstoffe als heute, aber nur in kleinen Mengen.

## Context

Kein Planetentyp hat Vorkommen von Kunstharz oder Tritium (`PlanetType::getDepositResources`), nur zufällige Asteroidenfelder. Damit hängen Verbundstoff, Rumpfplatte und Schildmodul in der Luft. Kleine Vorkommen gibt es schon am Start (Aluminium, Titan, Uran; T-262, T-292): Basisförderung mal 35.040, ein Zehntel. Ohne Abnehmer sind Titanbarren und Schildmodul.

## Decisions

### 2026-12-27 · Kunstharz und Tritium
Kunstharz auf Ozeanwelten, Tritium auf Eis- und Vulkanwelten (User, Vorschlag angenommen).

### 2026-12-27 · Erdähnlich breit, aber klein
Erdähnliche Planeten haben auch erweiterte Rohstoffe, nur in kleinen Mengen; ob sich der Abbau lohnt, hängt von Spielstand und Aktivität des Spielers ab (User). Verworfen: die Heimat knapper machen (ohne Uran und Titan).

## Open Questions

- Welche Rohstoffe zählen zu den erweiterten (Vorschlag: Aluminium, Titan, Uran, Kunstharz, Tritium), und wie klein ist klein (Vorschlag: ein Zehntel wie am Start)?
- Gilt das auch für bestehende erdähnliche Planeten (wie bei T-292 nachgetragen)?
- Abnehmer für Titanbarren und Schildmodul?

## Acceptance Criteria

- [ ] Ozeanwelten haben Kunstharz-, Eis- und Vulkanwelten Tritiumvorkommen (Test je Typ).
- [ ] Erdähnliche Planeten haben kleine Vorkommen der erweiterten Rohstoffe; die Menge ist kleiner als auf dem Spezialtyp (Test).
- [ ] Spielerwiki und Referenz beschreiben den Stand.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Versorger je Typ | 338 |

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

Offen bis zum Refinement

## Progress Log

- 2026-12-27 15:56 · created as Draft
