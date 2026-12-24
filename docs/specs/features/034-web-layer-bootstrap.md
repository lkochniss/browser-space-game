---
title: "034 — Symfony Web-Layer Bootstrap"
date: 2026-12-24
description: "Web-Grundgerüst: Controller, Layout, Startseite in der Demo-Umgebung"
---

# T-034: Symfony Web-Layer Bootstrap

- **Type**: Feature
- **Epic**: Web Layer & Auth
- **Domain**: User
- **Blocked By**: None
- **Dev Model**: sonnet
- **FX**: No
- **MIG**: No

## Summary

Web-Grundgerüst: Controller, Layout, Startseite in der Demo-Umgebung.

## Context

Erstes Ticket der kleinen Klick-Demo. Es gibt keine Route außer der Fehler-Vorschau, `src/Controller/` ist leer. Keine Anmeldung. Regeln: [Frontend-Guideline](../../development/frontend-guideline.md). Die Web-Demo nutzt wie die Konsole die Demo-Umgebung (`var/demo.db`).

## Decisions

### 2026-12-24 · Optik

Dunkles, schlichtes Weltraum-Layout mit Tailwind, Karten und Tabellen, Deutsch, auf dem Handy nutzbar. Verworfen: Konsolen-Optik; ungestaltet. (User)

### 2026-12-24 · Demo-Umfang

Erste Demo: Planet ansehen, bauen, ausbauen, abbrechen, Zeit vorspulen. Verworfen: zusätzlich Forschung und Schiffe; reine Ansicht. (User)

## Open Questions

None

## Acceptance Criteria

- [x] `/` antwortet mit 200 und zeigt ein Layout mit Titel und Platz für Meldungen (WebTestCase)
- [x] Ein dokumentierter Befehl im Handbuch startet die Web-Demo auf der Demo-Datenbank, ohne MySQL
- [x] Konsole und Web sehen denselben Spielstand
- [x] [manual] Seite im Browser öffnen

## Status

`Done`

## Learnings

- 2026-12-24 · dev · pitfall · DemoSession::reset() wirft außerhalb demo/test; compose setzt APP_ENV=dev: Web-Demo nur mit -e APP_ENV=demo.
- 2026-12-24 · dev · pitfall · WebTestCase mit SQLite im Speicher verliert die DB beim Kernel-Reboot: $client->disableReboot().
- 2026-12-24 · dev · fit · right: kleines Gerüst
- 2026-12-24 · tester · aha · Web/Konsole prüfen ohne var/demo.db anzufassen: -v <scratch>:/var/www/html/var beim docker compose run.
- 2026-12-24 · tester · fit · right: ein Controller
- 2026-12-24 · qa · fit · right: Controller und Vorlagen

## Progress Log

- 2026-12-24 09:30 · für die erste Web-Demo überarbeitet
- 2026-12-24 10:57 · Draft → Ready · refined with user: demo block
- 2026-12-24 11:05 · base 3a1289b, dev in worktree
- 2026-12-24 11:05 · Ready → In Progress · delivery started
- 2026-12-24 11:06 · dev done: HomeController, German layout with message area, handbook command
- 2026-12-24 11:08 · In Progress → In QA
- 2026-12-24 11:09 · In QA → In Acceptance · QA pass: 761 tests
- 2026-12-24 11:09 · In Acceptance → Awaiting Manual Check
- 2026-12-24 16:35 · Awaiting Manual Check → Done · manual check passed 2026-12-24 (user)
