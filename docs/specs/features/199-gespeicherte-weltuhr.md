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

### 2026-12-24 · Zeit läuft offline weiter

Spielzeit = echte Zeit plus gespeicherter Offset; Vorspulen erhöht den Offset. Verworfen: Zeit steht bis zum Klick. (User)

## Open Questions

None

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

`In QA`

## Learnings

- 2026-12-24 · dev · pitfall · Gespeicherter Offset macht Fehlsprünge dauerhaft: Vorspulen ist bis Jahr 9000 begrenzt. now() einmal je Rechnung holen.
- 2026-12-24 · dev · aha · Neue Tabelle für alte Demo-Spielstände: DemoSession::addMissingWorldClock() (SchemaTool mit einer Entity), kein Reset.
- 2026-12-24 · dev · fit · right: Verdrahtung und alte Spielstände
- 2026-12-24 · tester · aha · Private Aliase je Umgebung prüfen: tests/Common/ClockWiringTest.php (anonymer Kernel + CompilerPass).
- 2026-12-24 · tester · fit · right: eine Klasse plus Verdrahtung

## Progress Log

- 2026-12-24 09:30 · created as Draft
- 2026-12-24 10:57 · Draft → Ready · refined with user: demo block
- 2026-12-24 11:07 · base 38c536f, dev in worktree
- 2026-12-24 11:07 · Ready → In Progress · delivery started
- 2026-12-24 11:10 · dev done: StoredClock with offset in world_clock, old saves keep working
- 2026-12-24 11:12 · In Progress → In QA
