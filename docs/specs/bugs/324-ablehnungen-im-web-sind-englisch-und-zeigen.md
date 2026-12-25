---
title: "Ablehnungen im Web sind englisch und zeigen UUIDs"
date: 2026-12-25
description: "Sperrgruende und Ablehnungen kommen als rohe Exception-Texte, z. B. 'Planet \"26eca819-...\" needs a finished SHIPYARD' an jedem Schiffstyp (QA 315)."
---

# 324 — Ablehnungen im Web sind englisch und zeigen UUIDs

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: frontend
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Sperrgründe und Ablehnungen im Web sind englische Exception-Texte mit UUIDs. Die Web-Seiten zeigen
künftig deutsche Sätze mit lesbaren Namen.

## Context

Alle Web-Seiten geben `getMessage()` aus (Befund QA 315 und 316).

## Decisions

### Übersetzung in der Web-Schicht (2026-12-25, PO)

Eine Stelle übersetzt Domain-Exceptions und Sperrgründe in deutsche Sätze mit den Namen der Oberfläche
(Gebäude, Rohstoffe, Forschungen, Planet wie in der Oberfläche). Exception-Texte, Konsole und Logs
bleiben englisch. Verworfen: Exception-Meldungen selbst übersetzen.

### Dev-Modell (2026-12-25)

opus: viele Exception-Klassen, jede Web-Seite betroffen.

## Open Questions

Keine

## Acceptance Criteria

- [x] Ein neues Spiel zeigt auf `/fleets` als Sperrgrund einen deutschen Satz mit "Raumwerft", ohne UUID (WebTest).
- [x] Jede Domain-Exception, die eine Web-Aktion oder -Seite erreichen kann, hat einen deutschen Text; ein Test
      schlägt fehl, wenn eine neue ohne Text hinzukommt.
- [x] Kein Web-Text enthält eine UUID oder einen Enum-Wert wie `iron_bar` (Test über die Sperrgründe und
      Ablehnungen der Seiten Status, Forschung, Schiffe, Galaxie, auch Wartegründe).
- [x] Die Texte nennen dieselben Zahlen wie bisher (fehlende Menge, Grenze, Stufe) (Test).
- [x] Konsole und Exception-Meldungen bleiben unverändert.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Mehrsprachigkeit, Übersetzungskomponente | nicht verlangt |

## Affected Tests

| Test | What is added |
|------|---------------|
| Web-Tests der vier Seiten | deutsche Texte |

## Fixtures Needed

None

## Status

`Done`

## Learnings

- 2026-12-25 · dev · pitfall · Neue Domain-Exception braucht Text in RefusalText plus Fall in RefusalTextTest oder Eintrag in NOT_IN_THE_WEB; View-Objekte mit fertigem String für die Konsole brauchen ein zweites Feld cause.
- 2026-12-25 · dev · fit · right: viele Stellen
- 2026-12-25 · doc · fit · right: drei Dateien
- 2026-12-25 · tester · fit · right: vier Seiten
- 2026-12-25 · tester · pitfall · Kopie des Worktrees ohne var/tailwind liefert auf jeder Web-Seite 500.
- 2026-12-25 · qa · fit · right: viele Klassen
- 2026-12-25 · qa · pitfall · RefusalTextTest erkennt neue werfende Dateien, nicht neue Web-Aufrufer: bei neuen Web-Aktionen NOT_IN_THE_WEB von Hand prüfen.

## Progress Log

- 2026-12-25 06:15 · created as Draft
- 2026-12-25 06:59 · Draft → Ready · Ziel klar aus Befund
- 2026-12-25 06:59 · base bd4960a
- 2026-12-25 06:59 · Ready → In Progress · delivery started
- 2026-12-25 07:07 · dev done: RefusalText; 1509 green; PO: player id on status page is out of scope
- 2026-12-25 07:11 · tests: AC1-5 mapped, 1516 green; docs committed
- 2026-12-25 07:11 · In Progress → In QA
- 2026-12-25 07:13 · In QA → In Acceptance · QA pass: 1516 green
- 2026-12-25 07:13 · In Acceptance → Done · PO accepted
