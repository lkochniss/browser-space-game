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
- **FX**: No
- **MIG**: No

## Summary

Web-Grundgerüst: Controller, Layout, Startseite in der Demo-Umgebung.

## Context

Erstes Ticket der kleinen Klick-Demo. Es gibt keine Route außer der Fehler-Vorschau, `src/Controller/` ist leer. Keine Anmeldung. Regeln: [Frontend-Guideline](../../development/frontend-guideline.md). Die Web-Demo nutzt wie die Konsole die Demo-Umgebung (`var/demo.db`).

## Decisions

Vorschläge stehen im Context und in den Fragen, entschieden wird im Refinement.

## Open Questions

- Nur Deutsch? Empfehlung: ja, Übersetzung (T-056) später.

## Acceptance Criteria

- [ ] `/` antwortet mit 200 und zeigt ein Layout mit Titel und Platz für Meldungen (WebTestCase)
- [ ] Ein dokumentierter Befehl im Handbuch startet die Web-Demo auf der Demo-Datenbank, ohne MySQL
- [ ] Konsole und Web sehen denselben Spielstand
- [ ] [manual] Seite im Browser öffnen

## Status

`Draft`

## Progress Log

- 2026-12-24 09:30 · für die erste Web-Demo überarbeitet
