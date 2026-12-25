---
title: "Web-Seite Galaxie mit Kolonisieren"
date: 2026-12-25
description: "Systeme ansehen und Planeten kolonisieren geht im Browser."
---

# 316 — Web-Seite Galaxie mit Kolonisieren

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: frontend
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Systeme ansehen und Planeten kolonisieren geht im Browser.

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

- [x] `GET /galaxy` zeigt die Systeme mit Entfernung vom Heimatsystem und ihre Planeten (Typ, Größe, frei oder eigen), mit derselben Sichtbarkeit wie die Konsole (WebTest).
- [x] Mit einem verfügbaren Kolonieschiff lässt sich ein freier Planet wählen; die Vorschau nennt Dauer, Stopps und Vorräte ohne Zustandsänderung, die Bestätigung startet den Flug (WebTest).
- [x] Laufende Kolonieflüge zeigen Restzeit bzw. Wartegrund und lassen sich abbrechen (WebTest).
- [x] Ohne Kolonieschiff oder bei Ablehnung steht der Grund als Text, nichts ändert sich; falsches CSRF-Token ergibt 403 (WebTest).
- [x] Eine gegründete Kolonie erscheint auf der Statusseite (WebTest).
- [x] Bei 360 px rollt die Seite nicht seitlich; `demo.md` beschreibt Seite und Routen.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| grafische Karte, Sonden und Erkundung | spätere Tickets |

## Affected Tests

| Test | What is added |
|------|---------------|
| neuer `WebTestCase` je Seite | ACs oben |

## Fixtures Needed

None

## Status

`Done`

## Learnings

- 2026-12-25 · dev · pitfall · Web-Tests für /galaxy brauchen PlayerSystemDiscovery; ColonyFlightPreview::supplies ist der Tankverbrauch, nicht die Vorräte (provisions).
- 2026-12-25 · dev · gap · Konsole hat zwei Sichtbarkeiten: Galaxy Overview nur entdeckte Systeme, Colonize Planet alle; Web nimmt entdeckte.
- 2026-12-25 · dev · fit · right: 315-Muster trug
- 2026-12-25 · doc · fit · easy: fünf kleine Änderungen
- 2026-12-25 · tester · fit · right: 315-Muster
- 2026-12-25 · tester · pitfall · ceil bei 0.1*1.5 in provisionsFor rundet 15 je Tick auf 16 (Wüste 1536 statt 1440).
- 2026-12-25 · qa · fit · right: Sichtbarkeit und Flugzustände
- 2026-12-25 · qa · pitfall · ShipRepository::findOwnedBy belegt Besitz am Schiff, nicht am Liegeplatz: Lagerbestände von ship->getPlanet() nur nach isOwnedBy zeigen.

## Progress Log

- 2026-12-25 05:27 · created as Draft
- 2026-12-25 05:27 · Draft → Ready · vom User gewünscht
- 2026-12-25 06:15 · base 6856152
- 2026-12-25 06:15 · Ready → In Progress · delivery started
- 2026-12-25 06:20 · dev done: /galaxy with preview, start, abort; 1463 green
- 2026-12-25 06:25 · tests: GalaxyPageTest, 1483 green; docs committed
- 2026-12-25 06:25 · In Progress → In QA
- 2026-12-25 06:30 · In QA → In Acceptance · QA pass; should-fix (fremder Lagerbestand) behoben, 1484 green
- 2026-12-25 06:30 · In Acceptance → Done · PO accepted
