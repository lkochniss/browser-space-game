---
title: "Tests parallel ausführen"
date: 2026-12-24
description: "Die volle Suite läuft mit 4 Prozessen statt seriell (32 s auf 14 s)."
---

# 268 — Tests parallel ausführen

## Type, Epic, Domain

- **Type**: TechDebt
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Die volle Suite läuft mit 4 Prozessen statt seriell (32 s auf 14 s).

## Risk If Ignored

Jeder Schritt der Lieferung wartet unnötig auf die Tests; die Zeit wächst mit jedem Ticket.

## Refactor Strategy

`brianium/paratest` als Entwicklungs-Abhängigkeit. Jeder Prozess hat seine eigene SQLite-Datenbank im Speicher, weitere Anpassungen sind nicht nötig.

## Decisions

### 2026-12-24 · 4 Prozesse

4 Prozesse (13 bis 14 s). Verworfen: 8 Prozesse (15 s, kein Gewinn). (PO)

## Open Questions

None

## Acceptance Criteria

- [x] Die volle Suite läuft mit 4 Prozessen grün, auch in zufälliger Reihenfolge
- [x] Das Handbuch nennt den parallelen Befehl als Standard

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

## Progress Log

- 2026-12-24 14:02 · created as Draft
- 2026-12-24 14:03 · Draft → Ready · user: test time
- 2026-12-24 14:03 · Ready → In Progress
- 2026-12-24 14:04 · In Progress → In QA
- 2026-12-24 14:04 · In QA → In Acceptance
- 2026-12-24 14:04 · In Acceptance → Done · 1061 green with 4 processes, 3 random orders
