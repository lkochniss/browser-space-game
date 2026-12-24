---
title: "Gemeinsame Spielsitzung für Konsole und Web"
date: 2026-12-24
description: "Spieler-Bootstrap, Zeit vorspulen und Status-Daten aus InteractiveDemoCommand in Services ziehen, die Web und Konsole nutzen"
---

# 198 — Gemeinsame Spielsitzung für Konsole und Web

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: Web Demo
- **Domain**: Demo
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Spieler-Bootstrap, Zeit vorspulen und Status-Daten aus InteractiveDemoCommand in Services ziehen, die Web und Konsole nutzen.

## Context

`InteractiveDemoCommand` (rund 1750 Zeilen) enthält selbst Logik: Bootstrap mit Startguthaben, die Reihenfolge von TickEngine und fünf globalen Services beim Vorspulen, das Zusammensuchen der Statusdaten. Ein Web-Controller müsste das kopieren. Siehe [demo.md](../../development/reference/demo.md) und [Handbuch](../../development/HANDBOOK.md).

## Decisions

### 2026-12-24 · Nur herausziehen

Reine Umstrukturierung, Verhaltensfehler haben eigene Tickets. Verworfen: gleich mit dem Zeitkern neu bauen (verzögert die Demo).

### 2026-12-24 · Spieler als Parameter

Services bekommen die Spieler-ID, nur der Demo-Einstieg kennt den festen Spieler.

### 2026-12-24 · Demo-Umfang

Erste Demo: Planet ansehen, bauen, ausbauen, abbrechen, Zeit vorspulen. Verworfen: zusätzlich Forschung und Schiffe; reine Ansicht. (User)

## Open Questions

None

## Acceptance Criteria

- [x] Ein Service liefert den festen Demo-Spieler und legt ihn mit Startguthaben an, falls er fehlt (Test für beides)
- [x] Ein Service "Zeit vorspulen" ruft TickEngine und alle globalen Tick-Services in heutiger Reihenfolge auf und liefert die Zähler (Test)
- [x] Ein Service liefert Status je Planet (Rohstoffe, Bevölkerung, Gebäude mit Fertigstellung, Strom, Lager, Queue, Slots) als View-Objekt ohne Konsolen-Formatierung (Test)
- [x] Die Konsole nutzt diese Services, Menü und Ausgaben bleiben unverändert (bestehende Tests grün, Smoke-Test Status und Tick Forward)
- [x] Kein Spielaktions-Code liegt nur im Konsolen-Command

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

`Done`

## Learnings

- 2026-12-24 · dev · pitfall · TimeAdvanceService nutzt AdjustableClock konkret; in dev/prod ist ClockInterface eine andere Instanz (SystemClock): Ticket 199 muss das lösen.
- 2026-12-24 · dev · gap · Build/Upgrade/CancelBuild-Commands tragen keine Spieler-ID: Ticket 200 braucht sie für die Besitzprüfung.
- 2026-12-24 · dev · pitfall · DemoSession::schemaExists() wertet jeden Fehler als 'kein Schema': veraltete demo.db kann --reset scheitern lassen.
- 2026-12-24 · dev · aha · Konsolen-Refactoring beweisen: Kopie ohne var/, gemeinsame demo.db, Menüeingaben per stdin, Zeitstempel normalisieren, diff.
- 2026-12-24 · dev · fit · right: Reset-Schutz und Uhr brauchten Urteil
- 2026-12-24 · tester · aha · InteractiveDemoCommand in-process testen: per Reflection aus dem Test-Container bauen, kernelEnv/projectDir/logger ersetzen, CommandTester::setInputs.
- 2026-12-24 · tester · pitfall · Bevölkerungs-Cap des Startplaneten ist 225 (Basis 100 + HQ 25 + HUB 100).
- 2026-12-24 · tester · fit · right: kleine Services, Konsolentest
- 2026-12-24 · qa · fit · right: Extraktion

## Progress Log

- 2026-12-24 09:30 · created as Draft
- 2026-12-24 10:57 · Draft → Ready · refined with user: demo block
- 2026-12-24 10:57 · base e5f74a6
- 2026-12-24 10:57 · Ready → In Progress · delivery started
- 2026-12-24 11:01 · dev done: DemoSession, TimeAdvanceService, PlayerStatusService; console output identical
- 2026-12-24 11:03 · tests: 757 green, AC5 for QA review
- 2026-12-24 11:03 · In Progress → In QA
- 2026-12-24 11:05 · In QA → In Acceptance · QA pass: 757 tests
- 2026-12-24 11:05 · In Acceptance → Done
