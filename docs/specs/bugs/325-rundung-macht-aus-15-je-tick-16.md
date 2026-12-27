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

- [x] Zuerst ein Test, der ohne die Änderung fehlschlägt.
- [x] 100 Einwohner mit Faktor 1,5 verbrauchen 15 je Tick; Kolonievorrat für 192 Ticks ist 2880 statt 3072 (Test).
- [x] 101 Einwohner verbrauchen weiter aufgerundet 16 (Test).
- [x] Volle Suite grün; Referenzseite und Wiki beschreiben den Stand.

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

`Done`

## Learnings

- 2026-12-27 · dev · aha · ceil/floor auf Float-Produkten nur ueber App\Common\ValueObject\Rounding; provisionsFor hatte die Verbrauchsformel doppelt.
- 2026-12-27 · po · gap · AC-Zahlen stammten von vor T-320 (96 statt 192 Ticks): Zahlen im Ticket gegen Code pruefen.
- 2026-12-27 · dev · fit · right: numerische Suche ueber alle Stellen
- 2026-12-27 · tester · pitfall · Lagervolumen summiert je StorageKind: Rest-Faelle brauchen ein Paar gleicher Art (1 Kupfer- + 12 Alubarren).
- 2026-12-27 · tester · fit · easy: Fixtures suchen
- 2026-12-27 · doc · fit · easy: drei kleine Edits
- 2026-12-27 · qa · aha · Python-Floats = PHP-Doubles: fractions.Fraction liefert den exakten Vergleich fuer Rundungsformeln.
- 2026-12-27 · qa · fit · right: alle Rundungsstellen geprueft

## Progress Log

- 2026-12-25 06:30 · created as Draft
- 2026-12-27 14:21 · Draft → Ready · PO 2026-12-27: mit User besprochen
- 2026-12-27 16:41 · base 1b5412b, branch wip/325
- 2026-12-27 16:41 · Ready → In Progress · delivery started
- 2026-12-27 16:47 · AC2 numbers corrected: 192 ticks since T-320, so 2880 instead of 3072 (PO)
- 2026-12-27 16:49 · In Progress → In QA
- 2026-12-27 16:55 · In QA → In Acceptance · QA pass: 1967 PHP, 42 JS
- 2026-12-27 16:55 · In Acceptance → Done
