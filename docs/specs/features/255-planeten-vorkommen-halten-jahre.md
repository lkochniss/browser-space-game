---
title: "Planeten-Vorkommen halten Jahre"
date: 2026-12-24
description: "Vorkommen auf Planeten so groß, dass eine Mine auf Stufe 5 zwei Spieljahre fördert."
---

# 255 — Planeten-Vorkommen halten Jahre

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Vorkommen auf Planeten reichen heute Stunden bis Tage. Sie sollen Jahre halten, solange man nicht enorm ausbaut.

## Context

Ein Tick sind 15 Minuten, ein Jahr 35.040 Ticks. Förderung je Tick: `ResourceProductionConfig`, je Mine mal Stufe. Start-Vorkommen: `ClaimStartPlanetCommandService`; andere Planeten: `PlanetType::generateDeposits`.

## Decisions

### 2026-12-24 · Maßstab

Eine Mine auf Stufe 5 fördert 2 Jahre (Stufe 1: 10 Jahre, Stufe 20: ein halbes Jahr). Menge je Rohstoff = Basisförderung × 350.400, für den Start also Eisen 3.504.000, Kohle 5.256.000, Kupfer 2.803.200, Silizium 2.102.400. Verworfen: 5 Jahre bei Stufe 5; 3 Jahre bei Stufe 1; unerschöpfliche Grundförderung. (User)

### 2026-12-24 · Andere Planeten

Gleicher Maßstab für einen mittelgroßen Planeten, Größe skaliert wie bisher. Asteroidenfelder bleiben unverändert: sie sind keine Planeten. (PO)

## Open Questions

None

## Acceptance Criteria

- [ ] Jedes Start-Vorkommen ist Basisförderung × 350.400 (Test)
- [ ] Jedes erzeugte Vorkommen eines mittelgroßen Planeten reicht bei Stufe 5 ohne Boni mindestens 2 Jahre; Größe skaliert die Menge (Test)
- [ ] Asteroidenfelder bleiben unverändert (Test)
- [ ] Bestehende Spielstände laden unverändert (Test)
- [ ] Wiki-Notiz unter `docs/wiki/` und technische Referenzseite beschreiben die Laufzeiten

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

Frischer Claim; erzeugte Planeten je Typ und Größe.

## Status

`Ready`

## Progress Log

- 2026-12-24 12:35 · created as Draft
- 2026-12-24 12:35 · Draft → Ready · user: level 5 mine lasts 2 years
