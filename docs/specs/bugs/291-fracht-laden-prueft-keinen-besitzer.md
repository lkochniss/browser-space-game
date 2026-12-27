---
title: "Fracht laden prüft keinen Besitzer"
date: 2026-12-24
description: "Ein Schiff an einem fremden Planeten kann über den Command dessen Bestand laden."
---

# 291 — Fracht laden prüft keinen Besitzer

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary


## Repro Steps

Siehe Summary und Akzeptanzkriterien.

## Expected vs Actual

Siehe Akzeptanzkriterien.

## Root Cause

`LoadCargoCommandService` prüft weder den Besitzer des Planeten noch der Station.

## Decisions

### Nur eigene Bestände (PO, 2026-12-27)

Laden geht nur dort, wo der Planet oder die Station dem Besitzer des Schiffs gehört. Verworfen: nur die Oberfläche einschränken.

### Dev-Modell (2026-12-27)

sonnet

## Open Questions

None

## Acceptance Criteria

- [x] Zuerst ein Test, der ohne die Änderung fehlschlägt.
- [x] Laden von Waren oder Menschen auf einem fremden oder freien Planeten oder einer fremden Station wird mit deutschem Text abgelehnt und ändert keine Zeile (Test).
- [x] Laden auf eigenen Planeten und Stationen geht wie bisher (Test).
- [x] Volle Suite grün; Referenzseite und Wiki beschreiben den Stand.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Plündern als Spielmechanik | eigenes Konzept |

## Affected Tests

| Test | What is added |
|------|---------------|
| PHPUnit je AC | siehe ACs |

## Fixtures Needed

Schiff an freiem und an fremdem Planeten mit Bestand

## Status

`Done`

## Learnings

- 2026-12-27 · dev · pitfall · RefusalTextTest verlangt fuer jede neue Domain-Exception Text und Fall; Schiffe nur mit setStation() haben keinen Besitzer.
- 2026-12-27 · dev · gap · Commands tragen keinen handelnden Spieler (Bau, Upgrade, Laden); fuer Mehrspieler eigenes Ticket.
- 2026-12-27 · dev · fit · right: ein Guard plus Meldung
- 2026-12-27 · tester · aha · DBAL-Snapshot aller Tabellen vor/nach (mit flush) beweist 'keine Zeile geaendert' (LoadCargoOwnershipTest::snapshot).
- 2026-12-27 · tester · fit · right: vier Orte, zwei Frachtarten
- 2026-12-27 · doc · fit · easy: drei kleine Edits
- 2026-12-27 · qa · aha · Fail-first ohne Code-Aenderung: docker compose run -v <alt>:/var/www/html/src/...:ro; falscher Pfad faellt still durch.
- 2026-12-27 · qa · fit · right: Guard plus Meldung

## Progress Log

- 2026-12-24 18:21 · created as Draft
- 2026-12-27 14:21 · Draft → Ready · PO 2026-12-27: mit User besprochen
- 2026-12-27 16:06 · base 7325420, branch wip/291
- 2026-12-27 16:06 · Ready → In Progress · delivery started
- 2026-12-27 16:12 · In Progress → In QA
- 2026-12-27 16:16 · In QA → In Acceptance · QA pass: 1926 PHP, 42 JS
- 2026-12-27 16:16 · In Acceptance → Done
