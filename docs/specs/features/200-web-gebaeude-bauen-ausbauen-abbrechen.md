---
title: "Web: Gebäude bauen, ausbauen, abbrechen"
date: 2026-12-24
description: "Auf der Statusseite Gebäude bauen und ausbauen, laufende Aufträge abbrechen, mit Kosten und Sperrgrund"
---

# 200 — Web: Gebäude bauen, ausbauen, abbrechen

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: Web Demo
- **Domain**: Building
- **Blocked By**: 045
- **Dev Model**: sonnet

## Summary

Auf der Statusseite Gebäude bauen und ausbauen, laufende Aufträge abbrechen, mit Kosten und Sperrgrund.

## Context

Konsole: `Build Building`, `Upgrade Building`, `Cancel Build`. Werte und Sperren siehe [buildings.md](../../development/reference/buildings.md), Regeln siehe [Frontend-Guideline](../../development/frontend-guideline.md).

## Decisions

Noch keine, wird im Refinement entschieden.

## Open Questions

None

## Acceptance Criteria

- [x] Je Gebäudetyp zeigt die Seite Kosten, Bauzeit und, falls gesperrt, den Grund als Text
- [x] Bauen, Ausbauen und Abbrechen dispatchen dieselben Commands wie die Konsole (WebTestCase prüft den Zustand im Repository)
- [x] Domain-Exceptions erscheinen als Meldung, der Zustand bleibt unverändert (Test je: zu wenig Rohstoffe, Queue voll, gesperrt)
- [x] Jede Aktion ist POST mit CSRF-Token, fremde Planeten-ID wird abgelehnt (Test)

## Manual Verification

In den gesammelten Testlauf 275 verschoben (Entscheidung Nutzer 2026-12-24); vorher prüft der PO per Screenshot.

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Abbruch-Exploit beheben | eigenes Bug-Ticket |
| Ohne Neuladen | später |

## Affected Tests

| Test | What is added |
|------|---------------|
| PHPUnit je AC | siehe ACs |

## Fixtures Needed

Werden im Refinement festgelegt.

## Status

`Done`

## Learnings

- 2026-12-24 · dev · pitfall · Ohne SecurityBundle: AccessDeniedHttpException direkt werfen; Formulare nutzen CsrfTokens, symfony/security-csrf ist per Advisory gesperrt.
- 2026-12-24 · dev · fit · right: CSRF und Vorschau zusätzlich
- 2026-12-24 · qa · aha · findBlocker() teilt die assert-Prüfungen mit der Ausführung; CsrfTokens und ownPlanet() sind die Vorlage für weitere Web-Aktionen.
- 2026-12-24 · qa · fit · right: Sicherheit sauber

## Progress Log

- 2026-12-24 09:30 · created as Draft
- 2026-12-24 10:57 · Draft → Blocked
- 2026-12-24 16:49 · Blocked → Ready · blockers done
- 2026-12-24 16:49 · base 94086d3
- 2026-12-24 16:49 · Ready → In Progress · delivery started, lean mode
- 2026-12-24 16:54 · In Progress → In QA · dev done, 1181 green; own CSRF service
- 2026-12-24 16:56 · In QA → In Acceptance · QA pass: 1181; PO screenshot 360px ok
- 2026-12-24 16:56 · In Acceptance → Done
