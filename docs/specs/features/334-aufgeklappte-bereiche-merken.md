---
title: "Aufgeklappte Bereiche merken"
date: 2026-12-25
description: "Aufklapp-Bereiche bleiben nach Aktionen und Neuladen offen."
---

# 334 — Aufgeklappte Bereiche merken

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: frontend
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Aufklapp-Bereiche wie "Laden und entladen" oder "Gebäude bauen" bleiben nach einer Aktion und nach dem
Neuladen offen.

## Context

Nach jeder Aktion und beim Neuladen durch den Countdown sind alle Bereiche wieder zu
([Frontend-Regeln](../../development/frontend-guideline.md)).

## Decisions

### Zustand im Browser merken (2026-12-25, User)

Ein Stimulus-Controller merkt je Seite und Bereich (stabile Kennung aus Planet, Gebäude oder Schiff) den
Zustand im `sessionStorage`. Er gilt für alle Aufklapp-Bereiche. Die zuletzt gewählte Ware und die Aktion im
Ladeformular bleiben ebenfalls gewählt. Verworfen: Speichern im Spielstand.

## Open Questions

Keine

## Acceptance Criteria

- [x] Jeder Aufklapp-Bereich auf Status, Forschung, Schiffe und Galaxie trägt eine stabile, eindeutige Kennung (WebTest).
- [x] Ein geöffneter Bereich ist nach Aktion, Ablehnung und Neuladen wieder offen, ein geschlossener bleibt zu (`node --test`).
- [x] Die zuletzt gewählte Ware im Ladeformular ist wieder gewählt (`node --test`).
- [x] Ist der Speicher nicht verfügbar, funktioniert die Seite wie heute (`node --test`).
- [x] In einem eigenen Testserver bleibt "Laden und entladen" nach dem Laden offen (Browser-Prüfung durch QA).

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Scrollposition, Speichern über Geräte | nicht verlangt |

## Affected Tests

| Test | What is added |
|------|---------------|
| Web-Tests, JS-Tests | ACs oben |

## Fixtures Needed

None

## Status

`Done`

## Learnings

- 2026-12-25 · dev · pitfall · toggle-Events steigen nicht auf (capture nötig); wiederhergestellte Formularwerte auch als Default setzen, sonst blockiert isFormBusy das Neuladen.
- 2026-12-25 · dev · fit · right: kleines Frontend
- 2026-12-25 · doc · fit · easy: eine Seite
- 2026-12-25 · tester · fit · right: Fake-DOM für Browserzustand
- 2026-12-25 · tester · pitfall · WorldTickServiceTest::test_chance_depends_only_on_seed_and_tick schlug einmal im vollen paratest-Lauf fehl und bestand beim Wiederholen: vermutlich flaky.
- 2026-12-25 · qa · fit · right: echter Browser
- 2026-12-25 · qa · aha · Browser-Prüfung: Windows-Chrome per DevTools aus PowerShell steuern (Port aus WSL nicht erreichbar); Testserver als eigener php-Container mit Scratch-SQLite auf anderem Port.

## Progress Log

- 2026-12-25 12:19 · created as Draft
- 2026-12-25 12:19 · Draft → Ready · Wunsch des Users
- 2026-12-25 12:19 · base 208c009
- 2026-12-25 12:19 · Ready → In Progress · delivery started
- 2026-12-25 12:22 · dev done: remember controller; last cargo action is marked and used by Enter
- 2026-12-25 12:27 · tests: AC1-4 mapped, AC5 (browser) for QA; 1640 PHP + 42 JS green
- 2026-12-25 12:27 · In Progress → In QA
- 2026-12-25 12:31 · In QA → In Acceptance · QA pass: 1640 PHP + 42 JS
- 2026-12-25 12:31 · In Acceptance → Done · PO accepted
