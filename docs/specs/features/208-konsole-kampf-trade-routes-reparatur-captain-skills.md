---
title: "Konsole: Kampf, Trade-Routes, Reparatur, Captain-Skills"
date: 2026-12-24
description: "Mechaniken, die nur in Tests laufen, ins Konsolen-Menü aufnehmen und TradeRouteProcessor beim Vorspulen aufrufen"
---

# 208 — Konsole: Kampf, Trade-Routes, Reparatur, Captain-Skills

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: Demo CLI
- **Domain**: Demo
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Mechaniken, die nur in Tests laufen, ins Konsolen-Menü aufnehmen und TradeRouteProcessor beim Vorspulen aufrufen.

## Context

Die Konsole ist primär ([Handbuch](../../development/HANDBOOK.md)), hat aber keinen Zugang zu `StartBattleCommand`, den Route-Commands, `RepairBuildingCommand`, Skillpunkten und "Captain abziehen". `TradeRouteProcessor` wird beim Vorspulen nicht aufgerufen.

## Decisions

Noch keine, wird im Refinement entschieden.

## Open Questions

- Gegen wen kämpft man in der Demo? Empfehlung: eine feste Piraten-Flotte im Heimatsystem als Übungsziel.

(PO, 2027-01-01) Der Kampfteil (Kampf starten) ist nach 074 gewandert.

## Acceptance Criteria

- [ ] Menüpunkte für Kampf starten, Route anlegen/pausieren/fortsetzen/abbrechen, Gebäude reparieren, Skillpunkt vergeben, Captain abziehen
- [ ] Beim Vorspulen werden aktive Trade-Routes verarbeitet (Test)
- [ ] Jede Aktion steht im Aktions-Protokoll
- [ ] Ein automatisierter Lauf mit Eingabe-Skript führt jeden neuen Menüpunkt einmal aus
- [ ] Wiki-Notiz unter `docs/wiki/` und technische Referenzseite beschreiben das geänderte Verhalten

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
