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
- **Blocked By**: 257
- **Dev Model**: sonnet

## Summary

Vorkommen auf Planeten reichen heute Stunden bis Tage. Sie sollen Jahre halten, solange man nicht enorm ausbaut.

## Context

Ein Tick sind 15 Minuten, ein Jahr 35.040 Ticks. Förderung je Tick: `ResourceProductionConfig`, je Mine mal Stufe. Start-Vorkommen: `ClaimStartPlanetCommandService`; andere Planeten: `PlanetType::generateDeposits`.

## Decisions

### 2026-12-24 · Maßstab

Eine Mine auf Stufe 5 fördert 2 Jahre (Stufe 1: 10 Jahre, Stufe 20: ein halbes Jahr). Menge je Rohstoff = Basisförderung × 350.400, für den Start also Eisen 3.504.000, Kohle 5.256.000, Kupfer 2.803.200, Silizium 2.102.400. Verworfen: 5 Jahre bei Stufe 5; 3 Jahre bei Stufe 1; unerschöpfliche Grundförderung. (User)

### 2026-12-24 · Andere Planeten

Gleicher Maßstab für einen mittelgroßen Planeten, Größe skaliert wie bisher. (PO)

### 2026-12-24 · Asteroidenfelder

Asteroidenfelder halten Tage bis Wochen (User). Je Rohstoff zufällig 200.000 bis 500.000 Einheiten: ein Bergungsschiff im Dauerbetrieb (50 je Minute) braucht für ein Feld mit einem Rohstoff 3 bis 7 Tage, mit drei Rohstoffen bis etwa 3 Wochen. Verworfen: Felder unverändert (heute 10 bis 40 Minuten je Rohstoff).

## Open Questions

None

## Acceptance Criteria

- [x] Jedes Start-Vorkommen ist Basisförderung × 350.400 (Test)
- [x] Jedes erzeugte Vorkommen eines mittelgroßen Planeten reicht bei Stufe 5 ohne Boni mindestens 2 Jahre; Größe skaliert die Menge (Test)
- [x] Jeder Rohstoff eines neu erzeugten Asteroidenfelds enthält 200.000 bis 500.000 Einheiten (Test)
- [x] Bestehende Spielstände laden unverändert (Test)
- [x] Wiki-Notiz unter `docs/wiki/` und technische Referenzseite beschreiben die Laufzeiten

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

`Done`

## Learnings

- 2026-12-24 · po · aha · Blockiertes Ticket: Stand als wip-Commit sichern und nach dem Blocker per cherry-pick auf main setzen.
- 2026-12-24 · tester · pitfall · DemoSession legt den Demo-Asteroiden nur an, wenn keiner gewürfelt wurde: Suche über den Namen ist flaky.
- 2026-12-24 · tester · fit · right: Verteilungstests
- 2026-12-24 · qa · pitfall · Nach cherry-pick über einen Blocker hinweg die geänderten Doku-Absätze gegen den neuen Stand lesen.
- 2026-12-24 · qa · fit · right: Werte, Doku, Verteilungstests

## Progress Log

- 2026-12-24 12:35 · created as Draft
- 2026-12-24 12:35 · Draft → Ready · user: level 5 mine lasts 2 years
- 2026-12-24 12:57 · Ready → Blocked
- 2026-12-24 13:22 · Blocked → Ready · 257 done
- 2026-12-24 13:22 · base ef4b019; dev applied on top of 257, 974 tests green
- 2026-12-24 13:22 · Ready → In Progress · delivery continued
- 2026-12-24 13:26 · In Progress → In QA
- 2026-12-24 13:27 · In QA → In Acceptance · QA pass: 1020 tests
- 2026-12-24 13:27 · In Acceptance → Done
