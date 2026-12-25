---
title: "Kleiner Transporter billiger und größer"
date: 2026-12-25
description: "Kleiner Transporter: 80 Eisenbarren, 200 m³ Laderaum, Reichweite 96."
---

# 329 — Kleiner Transporter billiger und größer

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: ship
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Der kleine Transporter kostet 80 Eisenbarren, fasst 200 m³ und kommt 96 Ticks weit.

## Context

Er kostet heute so viel wie das Kolonieschiff (150), fasst aber 100 statt 300 m³ und kommt nur halb so weit ([Schiffe](../../development/reference/ships.md)). Als Begleiter taugt er so nicht.

## Decisions

### Werte (2026-12-25, User)

80 Barren (vorher 150), 200 m³ (vorher 100), Reichweite 96 (vorher 48). Besatzung, Bauzeit, Tempo und die anderen Schiffe bleiben.

## Open Questions

Keine

## Acceptance Criteria

- [ ] Der kleine Transporter kostet 80 Eisenbarren; Web und Konsole zeigen das (Test).
- [ ] Er fasst 200 m³ (Test: Ladung genau 200 gelingt, 201 nicht).
- [ ] Seine Reichweite ist 96 Ticks, auch für schon gebaute Schiffe (Test).
- [ ] `ships.md` und Wiki nennen die neuen Werte.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Andere Schiffe | nicht verlangt |

## Affected Tests

| Test | What is added |
|------|---------------|
| Schiff- und Flottentests | ACs oben |

## Fixtures Needed

None

## Status

`In QA`

## Learnings

- 2026-12-25 · dev · pitfall · cargoVolumeCapacity ist am Schiff gespeichert, die Reichweite kommt live aus ShipType; Wertänderungen brauchen Nachrüsten in DemoSession plus Migration, neue SQL-Zugriffe in StockChangesOnlyInLedgerTest eintragen.
- 2026-12-25 · dev · fit · right: Tests umbauen
- 2026-12-25 · tester · fit · right: Hilfsfunktion korrigiert
- 2026-12-25 · tester · pitfall · CargoTransferTest::seedReadyTransport setzt cargoVolumeCapacity von Hand: Überlauf-Tests können aus dem falschen Grund grün bleiben.
- 2026-12-25 · doc · fit · right: Reichweiten nachgerechnet

## Progress Log

- 2026-12-25 11:48 · created as Draft
- 2026-12-25 11:48 · Draft → Ready · mit User besprochen
- 2026-12-25 11:48 · base 1e347cb
- 2026-12-25 11:48 · Ready → In Progress · delivery started
- 2026-12-25 11:57 · dev done: 80 bars, 200 m3 (also built ships), range 96; 1612 green
- 2026-12-25 12:02 · tests: AC1-3 mapped, AC4 docs; 1615 green
- 2026-12-25 12:02 · In Progress → In QA
