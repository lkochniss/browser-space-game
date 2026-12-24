---
title: "044 — Tick-Scheduler — Background-Worker"
date: 2026-12-24
description: "Tick-Scheduler als Wecker für advanceTo"
---

# T-044: Tick-Scheduler — Background-Worker

- **Type**: Feature
- **Epic**: Web Layer & Auth
- **Domain**: Tick
- **Blocked By**: 210
- **FX**: No
- **MIG**: No

## Summary

Tick-Scheduler als Wecker für advanceTo.

## Context

Der Scheduler ruft nur `advanceTo(now)` auf; die Welt führt eine Tick-Nummer, kein `lastTickAt` je System. Zeitmodell: [Architektur-Review](../../development/architecture-review-2026-12-24.md).

## Decisions

Vorschläge stehen im Context und in den Fragen, entschieden wird im Refinement.

## Open Questions

- Kann die Welt pausiert werden? Empfehlung: ja, Fälligkeiten verschieben sich.

## Acceptance Criteria

- [ ] Ein Command ruft `advanceTo(now)` auf und ist per Cron oder Messenger startbar
- [ ] Zwei gleichzeitige Läufe verarbeiten keinen Tick doppelt (Test)
- [ ] Nach Ausfall werden verpasste Ticks nachgeholt (Test)
- [ ] Seitenaufrufe starten keinen Lauf

## Status

`Draft`

## Progress Log

- 2026-12-24 09:30 · für die erste Web-Demo überarbeitet
