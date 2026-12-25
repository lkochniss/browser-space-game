---
title: "Erstes Kolonieschiff wartet auf Eisenbarren"
date: 2026-12-25
description: "Rund 213 Ticks Wartezeit, wenn zuerst geforscht wird (Spiellauf 2026-12-25)."
---

# 321 — Erstes Kolonieschiff wartet auf Eisenbarren

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: ship
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Das Kolonieschiff kostet 150 statt 300 Eisenbarren.

## Context

Die Wartezeit auf Barren war im Mittel gut 200 Ticks ([Spielläufe](../../development/playthroughs.md)).

## Decisions

### Schiff billiger (2026-12-25, User)

Ziel: höchstens ein halber Tag Wartezeit (48 Ticks). Nur das Kolonieschiff ändert sich. Verworfen: schnellere Hütte, unverändert.

### Kein Abbruch, Wartezeit bei Antriebsforschung (2026-12-25, PO)

Schiffsbau lässt sich nicht abbrechen, der Teil des AC entfällt. AC3 gilt für den Bauplan "Schiff direkt nach der Werft" (0 Ticks, vorher 22). Wer zuerst Antriebe erforscht, wartet 148 Ticks, davon 130 auf die Forschung und 18 auf Barren (vorher 178).

## Open Questions

Keine

## Acceptance Criteria

- [x] Das Kolonieschiff kostet 150 Eisenbarren; Web und Konsole zeigen das (Test).
- [x] Bau mit 150 gelingt, mit 149 nicht und ändert dann nichts (Test).
- [x] Ein Spiellauf vom echten Start (ein Blick je Tick) wartet ab fertiger Raumwerft höchstens 48 Ticks bis zum Baubeginn des Kolonieschiffs (Integrationstest; wird das verfehlt, Messwert berichten).
- [x] `ships.md` und Wiki nennen den neuen Preis.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Hüttenleistung, Forschungskosten | nicht verlangt |

## Affected Tests

| Test | What is added |
|------|---------------|
| Schiffbau- und Integrationstests | ACs oben |

## Fixtures Needed

None

## Status

`Done`

## Learnings

- 2026-12-25 · dev · gap · Vor einem Preis-Ticket messen, worauf gewartet wird: die 213 Ticks waren überwiegend Antriebsforschung. Schiffsbau lässt sich nicht abbrechen.
- 2026-12-25 · dev · fit · right: Messung
- 2026-12-25 · doc · fit · easy: drei Sätze
- 2026-12-25 · tester · fit · right: Mutation geprüft
- 2026-12-25 · qa · fit · easy: ein Wert

## Progress Log

- 2026-12-25 05:55 · created as Draft
- 2026-12-25 10:42 · Draft → Ready · vom User entschieden
- 2026-12-25 11:25 · base 592ab21
- 2026-12-25 11:25 · Ready → In Progress · delivery started
- 2026-12-25 11:35 · dev done: 150 bars; wait after shipyard 22->0 (ship first), 178->148 (research first, 130 research)
- 2026-12-25 11:37 · tests: AC1-3 mapped (AC3 also passes at old price), AC4 docs; 1611 green
- 2026-12-25 11:37 · In Progress → In QA
- 2026-12-25 11:39 · In QA → In Acceptance · QA pass: 1611 green
- 2026-12-25 11:39 · In Acceptance → Done · PO accepted
