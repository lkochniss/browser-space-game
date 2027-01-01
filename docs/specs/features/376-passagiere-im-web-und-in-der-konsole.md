---
title: "Passagiere im Web und in der Konsole ein- und ausladen"
date: 2026-12-31
description: "Menschen lassen sich nur per Command verladen; eine Ruine kann man so nicht mit Passagieren besiedeln (aus 361)."
---

# 376 — Passagiere im Web und in der Konsole ein- und ausladen

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Einwohner lassen sich wie Fracht auf Transporter und Kolonieschiffe laden und entladen, in Konsole und Web.

## Context

Passagiere gibt es nur als Command ([Ships](../../development/reference/ships.md)); eine Ruine kann man so nicht besiedeln (aus 361).

## Decisions

### Wie Fracht (2027-01-01, User)

Beim Laden und Entladen gibt man eine Zahl Einwohner an. Verworfen: nur zum Wiederbesiedeln.

## Open Questions

Keine

## Acceptance Criteria

- [x] In Konsole und Web lassen sich freie Einwohner laden und am eigenen Planeten entladen; Grenzen und Gründe wie beim bestehenden Command (Test)
- [x] Eine Ruine lässt sich so mit Spielaktionen wieder besiedeln (Test)
- [x] `ships.md` und die Wiki nennen den Weg (Code-Durchsicht)

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/Controller`, `tests/Demo/Command` | Kriterien oben |

## Fixtures Needed

Transporter, Heimat mit freien Einwohnern, Ruine.

## Status

`Done`

## Learnings

- 2027-01-01 · dev · pitfall · new Ship(TRANSPORT_LARGE) without cargoVolumeCapacity holds 0 m3 (FleetPageTest::addShip); use addFreighter() for load tests
- 2027-01-01 · dev · fit · right: few places

## Progress Log

- 2026-12-31 08:46 · created as Draft
- 2027-01-01 14:09 · Draft → Ready · user decided 2027-01-01
- 2027-01-01 15:36 · base a51aa20
- 2027-01-01 15:36 · Ready → In Progress · delivery started
- 2027-01-01 15:51 · dev done incl. tests and docs: 3179 green
- 2027-01-01 15:51 · In Progress → In QA
- 2027-01-01 15:54 · In QA → In Acceptance · QA pass: 172 affected, 3179 by dev
- 2027-01-01 15:54 · In Acceptance → Done · PO accepted
