---
title: "Rundung macht aus 15 je Tick 16 bei Wuesten-Kolonien"
date: 2026-12-25
description: "ceil auf 0.1*1.5 verlangt 1536 statt 1440 Wasser und Nahrung; der Verbrauch je Tick rundet vermutlich ebenso (Tester 316)."
---

# 325 — Rundung macht aus 15 je Tick 16 bei Wuesten-Kolonien

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary


## Repro Steps

Siehe Summary und Akzeptanzkriterien.

## Expected vs Actual

Siehe Akzeptanzkriterien.

## Root Cause

`PopulationConsumptionConfig::getDemandPerTick` rundet `people * (0.1 * 1.5)` mit `ceil` auf; aus 15 wird 16. Deckt auch T-267 ab.

## Decisions

### Vor dem Aufrunden glätten (PO, 2026-12-27)

Gleitkommareste werden vor `ceil` entfernt, an jeder Stelle, die den Bedarf berechnet. Verworfen: kaufmännisch runden (ändert echte Bruchteile).

### Dev-Modell (2026-12-27)

sonnet

## Open Questions

None

## Acceptance Criteria

- [ ] Zuerst ein Test, der ohne die Änderung fehlschlägt.
- [ ] 100 Einwohner mit Faktor 1,5 verbrauchen 15 je Tick; Kolonievorrat für 192 Ticks ist 1440 statt 1536 (Test).
- [ ] 101 Einwohner verbrauchen weiter aufgerundet 16 (Test).
- [ ] Volle Suite grün; Referenzseite und Wiki beschreiben den Stand.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| neue Verbrauchswerte | Balancing |

## Affected Tests

| Test | What is added |
|------|---------------|
| PHPUnit je AC | siehe ACs |

## Fixtures Needed

Wüstenplanet

## Status

`In Progress`

## Progress Log

- 2026-12-25 06:30 · created as Draft
- 2026-12-27 14:21 · Draft → Ready · PO 2026-12-27: mit User besprochen
- 2026-12-27 16:41 · base 1b5412b, branch wip/325
- 2026-12-27 16:41 · Ready → In Progress · delivery started
