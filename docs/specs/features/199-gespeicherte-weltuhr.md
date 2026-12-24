---
title: "Gespeicherte Weltuhr"
date: 2026-12-24
description: "Eine persistierte Uhr mit Offset statt AdjustableClock ab Jetzt, damit Vorspulen Neustarts und Web-Requests überlebt"
---

# 199 — Gespeicherte Weltuhr

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: Time Core
- **Domain**: Tick
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Eine persistierte Uhr mit Offset statt AdjustableClock ab Jetzt, damit Vorspulen Neustarts und Web-Requests überlebt.

## Context

`AdjustableClock` startet je Prozess bei "jetzt". In der Konsole geht vorgespulte Zeit beim Beenden verloren, im Web wäre sie nach jedem Request weg. Erster Schritt des Zeitkerns, siehe [Architektur-Review](../../development/architecture-review-2026-12-24.md).

## Decisions

Noch keine, wird im Refinement entschieden.

## Open Questions

- Läuft die Spielzeit in der Demo offline weiter? Empfehlung: ja (echte Zeit plus Offset).

## Acceptance Criteria

- [ ] Der Offset der Demo-Uhr wird gespeichert: nach Vorspulen um 1 h und Neustart zeigt die Uhr mindestens 1 h Vorsprung (Test)
- [ ] Alle Services lesen die Zeit über `ClockInterface`, auch `BattleResolver` (heute Zeilen 67 und 128 daran vorbei)
- [ ] Demo zurücksetzen setzt den Offset auf 0 (Test)
- [ ] Vorspulen um 0 oder negative Sekunden wird abgelehnt und ändert nichts (Test)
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
