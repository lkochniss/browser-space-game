---
title: "Kolonieschiff wartet ewig trotz scheinbar ausreichendem Lager"
date: 2026-12-27
description: "Der Verbrauch je Tick haelt den Bestand unter dem Bedarf, die Pruefung Lager >= Bedarf meldet das nicht."
---

# 337 — Kolonieschiff wartet ewig trotz scheinbar ausreichendem Lager

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: fleet
- **Blocked By**: None
- **Dev Model**: opus

## Summary


## Repro Steps

Siehe Summary und Akzeptanzkriterien.

## Expected vs Actual

Siehe Akzeptanzkriterien.

## Root Cause

Spiellauf T-330: Wüstenplanet braucht 3075 Wasser, das Lager fasst 3100, nach Produktion trinkt die Bevölkerung 38; mehr als 3062 sind nie da. `tooSmall` bleibt leer, der Spieler wartet ewig ohne Hinweis. Verwandt: `ColonizePlanetCommandService::plan`.

## Decisions

### Verbrauch mitrechnen (PO, 2026-12-27)

Als zu klein gilt ein Lager, dessen Grenze minus Verbrauch eines Ticks unter dem Bedarf liegt. Verworfen: Vorräte senken.

### Dev-Modell (2026-12-27)

opus: berührt Flug- und Gründungsprüfungen

## Open Questions

None

## Acceptance Criteria

- [ ] Zuerst ein Test, der ohne die Änderung fehlschlägt.
- [ ] Liegt Lagergrenze minus Verbrauch je Tick unter dem Startbedarf, nennt die Ablehnung das Lagerhaus als Abhilfe, in Web und Konsole (Test mit 3075 Bedarf, 3100 Grenze, 38 Verbrauch).
- [ ] Reicht der Rest aus, bleibt die Meldung wie bisher (Test).
- [ ] Dieselbe Regel gilt für jede Prüfung, die auf Vorrat warten lässt (Tank, Zwischenstopp); sonst im Ticket begründet.
- [ ] Volle Suite grün; Referenzseite und Wiki beschreiben den Stand.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| andere Verbrauchswerte | Balancing |

## Affected Tests

| Test | What is added |
|------|---------------|
| PHPUnit je AC | siehe ACs |

## Fixtures Needed

Wüstenkolonie-Ziel und Heimat mit einem Wasserlager

## Status

`In Progress`

## Progress Log

- 2026-12-27 15:23 · created as Draft
- 2026-12-27 15:23 · Draft → Ready · PO: Sackgasse aus T-330
- 2026-12-27 15:47 · base 82e180e, branch wip/337
- 2026-12-27 15:47 · Ready → In Progress · delivery started
