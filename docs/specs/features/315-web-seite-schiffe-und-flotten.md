---
title: "Web-Seite Schiffe und Flotten"
date: 2026-12-25
description: "Schiffe bauen und Flotten bewegen geht im Browser."
---

# 315 — Web-Seite Schiffe und Flotten

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: frontend
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Schiffe bauen und Flotten bewegen geht im Browser.

## Context

Im Web gibt es bisher Planetenansicht, Bauen, Ausbauen, Abbrechen und Vorspulen
([Demo](../../development/reference/demo.md#web-startseite-t-034-t-045)). Vom User am 2026-12-25 gewünscht.

## Decisions

### Aufbau (2026-12-25, PO)

Eigene Seite mit gemeinsamer Navigation (Status, Forschung, Schiffe, Galaxie; ein Partial im Layout, Einträge
nur für gebaute Seiten). Regeln der [Frontend-Guideline](../../development/frontend-guideline.md): Formulare
mit POST, CSRF und Redirect 303, dieselben Commands wie die Konsole, keine Spielregel im Template.

### Dev-Modell (2026-12-25)

opus: Zustände über Flug, Stopps und Kolonisation, viele Randfälle.

## Open Questions

Keine

## Acceptance Criteria

- [x] `GET /fleets` zeigt je Planet die Schiffe (Typ, Zustand, Tank) und alle Flotten mit Standort oder Ziel, Restzeit, Etappe und Wartegrund (WebTest).
- [x] Ein Schiff lässt sich bauen; gesperrte Typen nennen den Grund als Text (WebTest).
- [x] Aus angedockten Schiffen lässt sich eine Flotte bilden und wieder auflösen (WebTest).
- [x] Flug: Ziel wählen, Vorschau (Dauer, Ticks, Verbrauch, Zwischenstopps) ohne Zustandsänderung, dann bestätigen (WebTest).
- [x] Ein laufender oder wartender Mehrfachflug lässt sich abbrechen (WebTest).
- [x] Ablehnungen und fremde IDs (404) ändern nichts; falsches CSRF-Token ergibt 403 (WebTest).
- [x] Bei 360 px rollt die Seite nicht seitlich; `demo.md` beschreibt Seite und Routen.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Fracht, Bergung, Sonden, Captains, Handelsrouten | spätere Tickets |

## Affected Tests

| Test | What is added |
|------|---------------|
| neuer `WebTestCase` je Seite | ACs oben |

## Fixtures Needed

None

## Status

`Done`

## Learnings

- 2026-12-25 · dev · pitfall · WebTest mit disableReboot(): EntityManager wird zwischen Requests geleert, Entities neu laden (ORMInvalidArgumentException).
- 2026-12-25 · dev · aha · ObjectLabel und FleetOverviewService::targets() für Galaxie und Kolonisieren wiederverwenden; jeder neue Navi-Eintrag bricht die Navi-Assertion in ResearchPageTest.
- 2026-12-25 · dev · fit · right: Services und 314-Muster trugen
- 2026-12-25 · doc · fit · right: Doku-Abgleich
- 2026-12-25 · tester · fit · right: Muster trugen
- 2026-12-25 · tester · pitfall · Beim Abflug wird der Tank über den Etappenbedarf hinaus gefüllt, soweit Vorrat und Rückweg es erlauben.
- 2026-12-25 · qa · fit · right: Muster
- 2026-12-25 · qa · pitfall · Domain-Exceptions sind englisch mit UUIDs, Web-Seiten geben getMessage() direkt aus.

## Progress Log

- 2026-12-25 05:27 · created as Draft
- 2026-12-25 05:27 · Draft → Ready · vom User gewünscht
- 2026-12-25 06:04 · base 30a9cfc
- 2026-12-25 06:04 · Ready → In Progress · delivery started
- 2026-12-25 06:09 · dev done: /fleets with build, fleet, preview, abort; 1429 green
- 2026-12-25 06:13 · tests: FleetPageTest, 1463 green; docs committed
- 2026-12-25 06:13 · In Progress → In QA
- 2026-12-25 06:15 · In QA → In Acceptance · QA pass: 1463 green
- 2026-12-25 06:15 · In Acceptance → Done · PO accepted
