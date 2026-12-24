---
title: "Vollständigkeit aller Spiel-Configs und der Doku"
date: 2026-12-24
description: "Jeder Gebäude-, Schiffs-, Rohstoff- und Forschungstyp hat Config, Bezugsquelle, Referenz- und Wiki-Eintrag"
---

# 218 — Vollständigkeit aller Spiel-Configs und der Doku

## Type, Epic, Domain

- **Type**: TechDebt
- **Epic**: Game Integrity
- **Domain**: Common
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Jeder Gebäude-, Schiffs-, Rohstoff- und Forschungstyp hat Config, Bezugsquelle, Referenz- und Wiki-Eintrag.

## Context

Beispiel: Minen für Plastikharz und Tritium ohne Deposit. [Handbuch](../../development/HANDBOOK.md): Doku-Pflicht.

## Decisions

Noch keine, wird im Refinement entschieden.

## Open Questions

None

## Acceptance Criteria

- [ ] Je Typ: Kosten, Dauer und Volumen vorhanden (Test)
- [ ] Jeder Rohstoff, der als Kosten oder Rezept-Eingang vorkommt, hat eine Quelle (Test)
- [ ] Jede Mine hat mindestens einen Planetentyp mit passendem Deposit oder steht in einer begründeten Ausnahmeliste
- [ ] Jeder Typ kommt in Referenz und Wiki vor (Test; offene Lücken stehen in einer Liste, die nur schrumpfen darf)

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|
| PHPUnit je AC | siehe ACs |

## Fixtures Needed

Werden im Refinement festgelegt.

## Status

`Draft`

## Progress Log

- 2026-12-24 09:30 · created as Draft
