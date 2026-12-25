---
title: "Lagerausbau ist in der GUI nicht sichtbar und nicht abbrechbar"
date: 2026-12-25
description: "Ein laufender Ausbau eines Lagers (Depot) erscheint in der Web-Oberflaeche nicht und kann dort nicht abgebrochen werden (User-Meldung 2026-12-25)."
---

# 309 — Lagerausbau ist in der GUI nicht sichtbar und nicht abbrechbar

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: frontend
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Ein laufender Lagerausbau ist in der Tabelle "Lager" nicht zu sehen und lässt sich dort nicht abbrechen.

## Context

Web-Statusseite ([Demo](../../development/reference/demo.md#web-startseite-t-034-t-045)).

## Decisions

### Anzeige beim Lager (2026-12-25, User)

Die Zeile der betroffenen Lagerart zeigt den laufenden Neubau oder Ausbau eines Depots mit Restzeit und Abbrechen-Knopf. Verworfen: Fehlersuche in der Gebäudetabelle, Kartenlayout.

## Open Questions

Keine

## Acceptance Criteria

- [x] Während ein Depot gebaut oder ausgebaut wird, zeigt die Zeile der gewählten Lagerart "Ausbau läuft", den Platz nach Fertigstellung und die Restzeit (WebTest).
- [x] Dort lässt sich der Ausbau abbrechen (gleiche Aktion wie in der Gebäudetabelle); danach ist der Hinweis weg (WebTest).
- [x] Laufen mehrere Depot-Bauten, erscheint jeder in seiner Lagerart (WebTest).
- [x] Lagerarten ohne laufenden Bau bleiben unverändert (WebTest).
- [x] Bei 360 px ist der Knopf ohne seitliches Rollen erreichbar.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Abriss von Depots | nicht verlangt |

## Affected Tests

| Test | What is added |
|------|---------------|
| `StatusPageTest` | ACs oben |

## Fixtures Needed

None

## Status

`Done`

## Learnings

- 2026-12-25 · dev · pitfall · static fn-Closures in PlayerStatusService dürfen $this nicht nutzen; der Fehler zeigt sich erst zur Laufzeit.
- 2026-12-25 · dev · fit · easy: ein Service, ein Template
- 2026-12-25 · doc · fit · easy: ein Abschnitt
- 2026-12-25 · tester · fit · easy: eine Testdatei
- 2026-12-25 · tester · pitfall · Im WebTest dauert ein Depot 30 s; Lagergrenze des Startplaneten enthält Bonus anderer Gebäude (5275 statt 5000).
- 2026-12-25 · qa · fit · easy: klein

## Progress Log

- 2026-12-25 04:55 · created as Draft
- 2026-12-25 07:17 · Draft → Ready · vom User bestätigt
- 2026-12-25 07:18 · base 5d8473e
- 2026-12-25 07:18 · Ready → In Progress · delivery started
- 2026-12-25 07:21 · dev done: depot jobs with cancel in storage table; 1516 green
- 2026-12-25 07:24 · tests: AC1-4 mapped, AC5 checked by dev at 360 px; 1520 green
- 2026-12-25 07:24 · In Progress → In QA
- 2026-12-25 07:26 · In QA → In Acceptance · QA pass: 1520 green
- 2026-12-25 07:26 · In Acceptance → Done · PO accepted
