---
title: "Unendliche Forschung mit sinkendem Nutzen und steigenden Kosten"
date: 2026-12-24
description: "Forschung ohne Stufengrenze: der Nutzen nähert sich einer festen Grenze, die Kosten wachsen je Stufe. Die Antriebs-Effizienzforschung wird darauf umgestellt."
---

# 297 — Unendliche Forschung mit sinkendem Nutzen und steigenden Kosten

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Forschung ohne Stufengrenze: der Nutzen nähert sich einer festen Grenze, die Kosten wachsen je Stufe. Die Antriebs-Effizienzforschung wird darauf umgestellt.

## Context

Baut auf 295 auf.

## Decisions

### 2026-12-24 · Regel

Kosten wachsen immer weiter, Nutzen nähert sich nur einer Grenze; Faktor 1,6. Verworfen: feste 10 Stufen; Verbrauch quadratisch ohne Grenze. (User)

## Open Questions

Keine

## Acceptance Criteria

- [x] Beide Effizienzforschungen haben keine Stufengrenze (Test mit Stufe 50)
- [x] Verbrauchssenkung 40 % mal L² / (L² + 100), Tempo plus 100 % mal L / (L + 23); Stufe 10 ergibt 20 % und 30 % (Test)
- [x] Jeder Flug kostet mindestens 1 Einheit und wird aufgerundet; die Grenzen 40 % und 100 % werden bei keiner Stufe erreicht (Test)
- [x] Kosten und Dauer wachsen je Stufe um den Faktor 1,6, ohne Überlauf bei hohen Stufen; andere Forschungen bleiben unverändert (Test)
- [x] Ein ADR hält die Regel für alle künftigen unendlichen Forschungen fest: Nutzen mit fester Obergrenze, wachsende Kosten, Boni erst addieren dann Kurve, Mindestpreis, ab höheren Stufen seltene Rohstoffe, sobald diese erreichbar sind
- [x] Wiki-Notiz und technische Referenzseite beschreiben das Verhalten

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

None

## Status

`Done`

## Learnings

- 2026-12-24 · dev · aha · Bei unendlicher Forschung begrenzt das Lager, nicht die Stufe; seltene Rohstoffe höherer Stufen erst gegen die Lagergrenze prüfen.

## Progress Log

- 2026-12-24 18:55 · created as Draft
- 2026-12-24 18:55 · Draft → Ready · user agreed 2026-12-24
- 2026-12-24 18:55 · base 8af290f
- 2026-12-24 18:55 · Ready → In Progress · delivery started
- 2026-12-24 18:59 · In Progress → In QA · dev done, 1285 green
- 2026-12-24 19:00 · In QA → In Acceptance
- 2026-12-24 19:00 · In Acceptance → Done
