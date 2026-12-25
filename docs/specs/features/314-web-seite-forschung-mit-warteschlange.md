---
title: "Web-Seite Forschung mit Warteschlange"
date: 2026-12-25
description: "Forschen und vormerken geht im Browser wie in der Konsole."
---

# 314 — Web-Seite Forschung mit Warteschlange

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: frontend
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Forschen und vormerken geht im Browser wie in der Konsole.

## Context

Im Web gibt es bisher Planetenansicht, Bauen, Ausbauen, Abbrechen und Vorspulen
([Demo](../../development/reference/demo.md#web-startseite-t-034-t-045)). Vom User am 2026-12-25 gewünscht.

## Decisions

### Aufbau (2026-12-25, PO)

Eigene Seite mit gemeinsamer Navigation (Status, Forschung, Schiffe, Galaxie; ein Partial im Layout, Einträge
nur für gebaute Seiten). Regeln der [Frontend-Guideline](../../development/frontend-guideline.md): Formulare
mit POST, CSRF und Redirect 303, dieselben Commands wie die Konsole, keine Spielregel im Template.

### Dev-Modell (2026-12-25)

sonnet: Muster der vorhandenen Web-Aktionen.

## Open Questions

Keine

## Acceptance Criteria

- [x] `GET /research` zeigt je Forschung Name, Stufe, Kosten, Dauer und Zustand (möglich, gesperrt mit Grund als Text, läuft mit Restzeit, vorgemerkt), mit denselben Werten wie die Konsole (WebTest).
- [x] "Forschen" startet die Forschung, "Vormerken" reiht sie ein, "Entfernen" nimmt eine Vormerkung heraus, jeweils über die Commands der Konsole (WebTest, Zustand per Repository).
- [x] Ablehnungen (fehlende Rohstoffe, Sperre, falsches CSRF-Token) zeigen Meldung bzw. 403 und ändern nichts (WebTest).
- [x] Die Navigation führt zwischen Status und Forschung; bei 360 px rollt die Seite nicht seitlich (Tabellen in `overflow-x-auto`).
- [x] `demo.md` beschreibt Seite und Routen.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Forschungs-Abbruch, neue Forschungen | spätere Tickets |

## Affected Tests

| Test | What is added |
|------|---------------|
| neuer `WebTestCase` je Seite | ACs oben |

## Fixtures Needed

None

## Status

`Done`

## Learnings

- 2026-12-25 · dev · pitfall · StartResearchCommandService::findBlocker() meldet 'forscht bereits' vor Voraussetzungen und Kosten; Konsole nutzt für Liste und Warteschlange verschiedene Zielstufen.
- 2026-12-25 · po · gap · Ticket sagte nichts zur Labor- und Booster-Wahl; Web nimmt das stärkste Labor ohne Booster.
- 2026-12-25 · dev · fit · right: Muster der Web-Aktionen
- 2026-12-25 · doc · fit · easy: drei Textstellen
- 2026-12-25 · tester · fit · right: Web-Testmuster plus Konsolenvergleich
- 2026-12-25 · tester · pitfall · Start-Eisenmine ist Stufe 5: metallurgy ist nicht gesperrt, für gesperrte Fixture astronomy (HQ L2) nehmen.
- 2026-12-25 · qa · fit · right: Web-Muster

## Progress Log

- 2026-12-25 05:27 · created as Draft
- 2026-12-25 05:27 · Draft → Ready · vom User gewünscht
- 2026-12-25 05:55 · base ca50933
- 2026-12-25 05:55 · Ready → In Progress · delivery started
- 2026-12-25 05:58 · dev done: /research with queue and nav; 1404 green
- 2026-12-25 06:02 · tests: ResearchPageTest, 1429 green; docs committed
- 2026-12-25 06:02 · In Progress → In QA
- 2026-12-25 06:03 · In QA → In Acceptance · QA pass: 1429 green
- 2026-12-25 06:03 · In Acceptance → Done · PO accepted
