---
title: "Kurzer Lesefehler kann den Spielstand löschen"
date: 2026-12-24
description: "DemoSession wertet jeden Fehler beim Lesen als fehlendes Schema und baut die Datenbank dann neu."
---

# 250 — Kurzer Lesefehler kann den Spielstand löschen

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

`DemoSession` wertet jeden Fehler beim Lesen als fehlendes Schema. `getOrCreatePlayer()` ruft dann `reset()` auf, das alle Tabellen verwirft.

## Repro Steps

1. Spielstand anlegen.
2. Das erste `findAll()` scheitert vorübergehend (z. B. SQLite "database is locked"), der nächste Zugriff gelingt.
3. Der Spielstand wird verworfen und neu angelegt.

## Expected vs Actual

Erwartet: Fehlermeldung, Spielstand bleibt. Tatsächlich: Neuaufbau (aus dem Code hergeleitet, nicht nachgestellt).

## Root Cause

`src/Demo/Service/DemoSession.php`: `loadPlayers()` fängt jeden `Throwable`.

## Decisions

### 2026-12-24 · Nur bei fehlendem Schema aufbauen

Neu aufgebaut wird nur, wenn nachweislich keine Tabellen da sind oder `--reset` verlangt ist. Jeder andere Fehler wird durchgereicht. Passt ein alter Spielstand nicht zum Schema, gibt es eine Meldung mit dem Hinweis auf `--reset`.

## Open Questions

None

## Acceptance Criteria

- [x] Ein vorübergehender Lesefehler bei vorhandenem Spielstand löscht nichts und wird gemeldet (Test)
- [x] Eine leere Datenbank wird wie bisher aufgebaut (Test)
- [x] Ein veraltetes Schema führt zu einer Meldung statt zu Datenverlust; `--reset` baut neu auf (Test)

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

Spielstand mit veränderten Beständen.

## Status

`Done`

## Learnings

- 2026-12-24 · dev · pitfall · --reset darf nicht zuerst findPlayer() aufrufen, sonst ist ein veralteter Spielstand nie zu verwerfen.
- 2026-12-24 · dev · fit · right: ein Service
- 2026-12-24 · tester · fit · right: Fixtures wählen
- 2026-12-24 · qa · pitfall · reset() entscheidet selbst, ob es droppt: automatischer Aufbau darf nur createSchema aufrufen, nie reset().
- 2026-12-24 · qa · fit · right: Drop-Pfade

## Progress Log

- 2026-12-24 11:08 · created as Draft
- 2026-12-24 11:08 · Draft → Ready · data loss risk
- 2026-12-24 11:10 · base faea1b5, dev in worktree
- 2026-12-24 11:10 · Ready → In Progress · delivery started
- 2026-12-24 11:15 · dev done: read errors passed through, OutdatedSaveException, --reset rebuilds
- 2026-12-24 11:17 · In Progress → In QA
- 2026-12-24 11:21 · In QA → In Acceptance · QA pass, race closed by PO, 802 tests
- 2026-12-24 11:21 · In Acceptance → Done
